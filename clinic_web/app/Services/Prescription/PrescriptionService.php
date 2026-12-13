<?php

namespace App\Services\Prescription;

use App\Mail\PrescriptionSharedMail;
use App\Models\Clinic;
use App\Models\Consultation;
use App\Models\Followup;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionAudit;
use App\Models\PrescriptionItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Digital prescriptions. This service never invents clinical content: every
 * diagnosis, medicine, lab recommendation and note is supplied by the
 * treating doctor in $data.
 */
class PrescriptionService
{
    private const NUMBER_ATTEMPTS = 3;

    /**
     * Header fields the doctor can enter.
     *
     * @var list<string>
     */
    private const HEADER_FIELDS = [
        'symptoms',
        'diagnosis',
        'clinical_notes',
        'lab_recommendations',
        'follow_up_date',
        'follow_up_instructions',
    ];

    /**
     * Next prescription number for the clinic (RX-00001, ...). Call inside a
     * transaction so the lock is held until commit. Soft-deleted prescriptions
     * keep their number reserved.
     */
    public function nextNumber(int $clinicId): string
    {
        $last = Prescription::withTrashed()
            ->withoutGlobalScope('clinic')
            ->where('clinic_id', $clinicId)
            ->whereNotNull('prescription_no')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('prescription_no');

        $next = $last === null ? 1 : ((int) substr($last, (int) strrpos($last, '-') + 1)) + 1;

        return sprintf('RX-%05d', $next);
    }

    /**
     * Create a draft prescription with its medicine lines.
     *
     * @param  array<string, mixed>  $data  patient_id, consultation_id?, symptoms?, diagnosis?,
     *                                      clinical_notes?, lab_recommendations?, follow_up_date?,
     *                                      follow_up_instructions?, items[]
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function create(User $doctor, array $data): Prescription
    {
        if (! $doctor->isDoctor() || $doctor->clinic_id === null) {
            throw new AuthorizationException('Only a doctor can write a prescription.');
        }

        return $this->withNumberRetry(function () use ($doctor, $data): Prescription {
            $clinicId = (int) $doctor->clinic_id;
            $consultation = null;
            $patientId = (int) ($data['patient_id'] ?? 0);

            if (! empty($data['consultation_id'])) {
                $consultation = Consultation::withoutGlobalScope('clinic')
                    ->where('clinic_id', $clinicId)
                    ->findOrFail($data['consultation_id']);

                if ((int) $consultation->doctor_id !== (int) $doctor->id) {
                    throw new AuthorizationException('This consultation belongs to another doctor.');
                }

                $patientId = (int) $consultation->patient_id;

                $this->assertNoActivePrescription($consultation);
            }

            $patient = Patient::withoutGlobalScope('clinic')
                ->where('clinic_id', $clinicId)
                ->findOrFail($patientId);

            $prescription = Prescription::create([
                'clinic_id' => $clinicId,
                'prescription_no' => $this->nextNumber($clinicId),
                'consultation_id' => $consultation?->id,
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'prescribed_at' => now(),
                'status' => Prescription::STATUS_DRAFT,
                ...Arr::only($data, self::HEADER_FIELDS),
            ]);

            $this->replaceItems($prescription, $data['items'] ?? []);

            if ($consultation !== null) {
                $this->syncConsultation($consultation, $prescription);
            }

            $this->audit($prescription, $doctor, 'created', null, $this->snapshot($prescription));

            return $prescription->load('items');
        });
    }

    /**
     * Get or create the draft prescription of a consultation (used when the
     * consultation screen adds medicine lines one at a time).
     *
     * @throws ValidationException
     */
    public function draftForConsultation(Consultation $consultation): Prescription
    {
        $existing = Prescription::where('consultation_id', $consultation->id)
            ->where('status', Prescription::STATUS_DRAFT)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $this->assertNoActivePrescription($consultation);

        return $this->withNumberRetry(function () use ($consultation): Prescription {
            $clinicId = (int) $consultation->clinic_id;

            $prescription = Prescription::create([
                'clinic_id' => $clinicId,
                'prescription_no' => $this->nextNumber($clinicId),
                'consultation_id' => $consultation->id,
                'patient_id' => $consultation->patient_id,
                'doctor_id' => $consultation->doctor_id,
                'prescribed_at' => now(),
                'status' => Prescription::STATUS_DRAFT,
            ]);

            $this->audit($prescription, $consultation->doctor, 'created', null, $this->snapshot($prescription));

            return $prescription;
        });
    }

    /**
     * Update a draft. Only the treating doctor can edit, and only while draft.
     * Header fields not present in $data are left untouched; `items`, when
     * present, replaces all medicine lines.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updateDraft(Prescription $prescription, User $doctor, array $data): Prescription
    {
        return DB::transaction(function () use ($prescription, $doctor, $data): Prescription {
            $prescription = $this->lock($prescription);

            $this->assertTreatingDoctor($prescription, $doctor);
            $this->assertDraft($prescription);

            $before = $this->snapshot($prescription);

            $prescription->update(Arr::only($data, self::HEADER_FIELDS));

            if (array_key_exists('items', $data)) {
                $this->replaceItems($prescription, $data['items']);
            }

            $this->audit($prescription, $doctor, 'updated', $before, $this->snapshot($prescription));

            return $prescription->load('items');
        });
    }

    /**
     * Sign off a draft: it becomes immutable, gets the doctor's typed
     * signature name, and schedules the follow-up when a date was entered.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function finalize(Prescription $prescription, User $doctor): Prescription
    {
        return DB::transaction(function () use ($prescription, $doctor): Prescription {
            $prescription = $this->lock($prescription);

            $this->assertTreatingDoctor($prescription, $doctor);
            $this->assertDraft($prescription);

            if (! $prescription->items()->exists()) {
                throw ValidationException::withMessages([
                    'items' => ['Add at least one medicine before finalizing the prescription.'],
                ]);
            }

            $before = $this->snapshot($prescription);

            $prescription->update([
                'status' => Prescription::STATUS_FINAL,
                'doctor_signature_name' => $doctor->name,
                'finalized_at' => now(),
                'finalized_by' => $doctor->id,
            ]);

            $this->scheduleFollowup($prescription);

            $this->audit($prescription, $doctor, 'finalized', $before, $this->snapshot($prescription));

            return $prescription->load('items');
        });
    }

    /**
     * Amend a finalized prescription. The original is kept and marked
     * "amended"; a new, finalized prescription links back to it. Fields and
     * medicines missing from $data are copied from the original.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function amend(Prescription $original, User $doctor, array $data, string $reason): Prescription
    {
        return $this->withNumberRetry(function () use ($original, $doctor, $data, $reason): Prescription {
            $original = $this->lock($original);

            $this->assertTreatingDoctor($original, $doctor);

            if (! $original->isFinal()) {
                throw ValidationException::withMessages([
                    'status' => ['Only a finalized prescription can be amended.'],
                ]);
            }

            $originalBefore = $this->snapshot($original);

            $fields = [];
            foreach (self::HEADER_FIELDS as $field) {
                $fields[$field] = array_key_exists($field, $data) ? $data[$field] : $original->{$field};
            }

            $items = array_key_exists('items', $data)
                ? $data['items']
                : $original->items->map(fn (PrescriptionItem $item): array => $item->only([
                    'medicine_id', 'medicine_name', 'dosage', 'frequency', 'duration', 'food_timing', 'instructions',
                ]))->all();

            $amendment = Prescription::create([
                'clinic_id' => $original->clinic_id,
                'prescription_no' => $this->nextNumber((int) $original->clinic_id),
                'consultation_id' => $original->consultation_id,
                'patient_id' => $original->patient_id,
                'doctor_id' => $original->doctor_id,
                'prescribed_at' => now(),
                'status' => Prescription::STATUS_FINAL,
                'amended_from_id' => $original->id,
                'amendment_reason' => $reason,
                'doctor_signature_name' => $doctor->name,
                'finalized_at' => now(),
                'finalized_by' => $doctor->id,
                ...$fields,
            ]);

            $this->replaceItems($amendment, $items);

            $original->update(['status' => Prescription::STATUS_AMENDED]);

            $originalDate = $original->follow_up_date?->toDateString();
            if ($amendment->follow_up_date !== null && $amendment->follow_up_date->toDateString() !== $originalDate) {
                $this->scheduleFollowup($amendment);
            }

            $this->audit($original, $doctor, 'amended', $originalBefore, $this->snapshot($original), "Superseded by {$amendment->prescription_no}: {$reason}");
            $this->audit($amendment, $doctor, 'amended', $originalBefore, $this->snapshot($amendment), "Amends {$original->prescription_no}: {$reason}");

            return $amendment->load('items');
        });
    }

    /**
     * Append a medicine line to a draft.
     *
     * @param  array<string, mixed>  $data  medicine_name, medicine_id?, dosage?, frequency?, duration?, food_timing?, instructions?
     *
     * @throws ValidationException
     */
    public function addItem(Prescription $prescription, array $data, ?User $actor = null): PrescriptionItem
    {
        $this->assertDraft($prescription);

        $item = $prescription->items()->create($this->itemAttributes(
            $prescription,
            $data,
            ((int) $prescription->items()->max('sort_order')) + 1,
        ));

        if ($actor !== null) {
            $this->audit($prescription, $actor, 'updated', null, null, "Medicine added: {$item->medicine_name}");
        }

        return $item->setRelation('prescription', $prescription);
    }

    /**
     * Remove a medicine line from a draft.
     *
     * @throws ValidationException
     */
    public function removeItem(PrescriptionItem $item, ?User $actor = null): void
    {
        $prescription = $item->prescription;

        $this->assertDraft($prescription);

        $name = $item->medicine_name;
        $item->delete();

        if ($actor !== null) {
            $this->audit($prescription, $actor, 'updated', null, null, "Medicine removed: {$name}");
        }
    }

    /**
     * Record an entry in the prescription's audit trail.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function audit(
        Prescription $prescription,
        User $user,
        string $action,
        ?array $before = null,
        ?array $after = null,
        ?string $note = null,
    ): PrescriptionAudit {
        return PrescriptionAudit::create([
            'clinic_id' => $prescription->clinic_id,
            'prescription_id' => $prescription->id,
            'user_id' => $user->id,
            'action' => $action,
            'before' => $before,
            'after' => $after,
            'note' => $note,
            'ip_address' => request()?->ip(),
        ]);
    }

    /**
     * Header and medicine lines as a plain array, stored in audit JSON.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Prescription $prescription): array
    {
        $prescription->refresh();

        return [
            'prescription_no' => $prescription->prescription_no,
            'status' => $prescription->status,
            'patient_id' => $prescription->patient_id,
            'doctor_id' => $prescription->doctor_id,
            'consultation_id' => $prescription->consultation_id,
            'symptoms' => $prescription->symptoms,
            'diagnosis' => $prescription->diagnosis,
            'clinical_notes' => $prescription->clinical_notes,
            'lab_recommendations' => $prescription->lab_recommendations,
            'follow_up_date' => $prescription->follow_up_date?->toDateString(),
            'follow_up_instructions' => $prescription->follow_up_instructions,
            'amended_from_id' => $prescription->amended_from_id,
            'amendment_reason' => $prescription->amendment_reason,
            'doctor_signature_name' => $prescription->doctor_signature_name,
            'finalized_at' => $prescription->finalized_at?->toIso8601String(),
            'items' => $prescription->items()->get()->map(fn (PrescriptionItem $item): array => $item->only([
                'medicine_id', 'medicine_name', 'dosage', 'frequency', 'duration', 'food_timing', 'instructions',
            ]))->all(),
        ];
    }

    /**
     * Variables for the A4 / print views.
     *
     * @return array<string, mixed>
     */
    public function viewData(Prescription $prescription): array
    {
        $prescription->load(['items', 'patient', 'doctor', 'doctorProfile', 'amendedFrom', 'amendments']);

        $clinic = Clinic::findOrFail($prescription->clinic_id);

        return [
            'prescription' => $prescription,
            'clinic' => $clinic,
            'patient' => $prescription->patient,
            'doctorProfile' => $prescription->doctorProfile,
            'logoSrc' => $this->logoDataUri($clinic),
            'foodTimingLabels' => Prescription::foodTimingLabels(),
        ];
    }

    public function renderPdf(Prescription $prescription): DomPdf
    {
        return Pdf::loadView('clinic.prescriptions.pdf.a4', $this->viewData($prescription) + ['printMode' => false])
            ->setPaper('a4');
    }

    public function pdfFileName(Prescription $prescription): string
    {
        return $prescription->prescription_no.'.pdf';
    }

    /**
     * Email the finalized prescription PDF to an authorized recipient.
     *
     * @throws ValidationException
     */
    public function share(Prescription $prescription, User $user, string $email): void
    {
        if (! $prescription->isFinal()) {
            throw ValidationException::withMessages([
                'email' => ['Only a finalized prescription can be shared.'],
            ]);
        }

        $pdf = $this->renderPdf($prescription)->output();

        Mail::to($email)->send(new PrescriptionSharedMail(
            $prescription->loadMissing(['patient', 'doctor']),
            Clinic::findOrFail($prescription->clinic_id),
            $pdf,
            $this->pdfFileName($prescription),
        ));

        $this->audit($prescription, $user, 'shared', null, null, "Emailed to {$email}");
    }

    private function logoDataUri(Clinic $clinic): ?string
    {
        if ($clinic->logo_path === null) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($clinic->logo_path)) {
            return null;
        }

        $mime = $disk->mimeType($clinic->logo_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($disk->get($clinic->logo_path));
    }

    private function scheduleFollowup(Prescription $prescription): void
    {
        if ($prescription->follow_up_date === null) {
            return;
        }

        Followup::create([
            'clinic_id' => $prescription->clinic_id,
            'patient_id' => $prescription->patient_id,
            'doctor_id' => $prescription->doctor_id,
            'consultation_id' => $prescription->consultation_id,
            'followup_date' => $prescription->follow_up_date,
            'status' => 'pending',
            'notes' => $prescription->follow_up_instructions,
        ]);
    }

    /**
     * Fill empty consultation diagnosis / notes with what the doctor wrote on
     * the prescription (never overwrites existing consultation content).
     */
    private function syncConsultation(Consultation $consultation, Prescription $prescription): void
    {
        $updates = [];

        if (blank($consultation->diagnosis) && filled($prescription->diagnosis)) {
            $updates['diagnosis'] = $prescription->diagnosis;
        }

        if (blank($consultation->notes) && filled($prescription->clinical_notes)) {
            $updates['notes'] = $prescription->clinical_notes;
        }

        if ($updates !== []) {
            $consultation->update($updates);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function replaceItems(Prescription $prescription, array $items): void
    {
        $prescription->items()->delete();

        $sort = 0;
        foreach ($items as $item) {
            if (blank($item['medicine_name'] ?? null)) {
                continue;
            }

            $prescription->items()->create($this->itemAttributes($prescription, $item, ++$sort));
        }

        $prescription->unsetRelation('items');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function itemAttributes(Prescription $prescription, array $data, int $sortOrder): array
    {
        return [
            'clinic_id' => $prescription->clinic_id,
            'medicine_id' => $data['medicine_id'] ?? null,
            'medicine_name' => $data['medicine_name'],
            'dosage' => $data['dosage'] ?? null,
            'frequency' => $data['frequency'] ?? null,
            'duration' => $data['duration'] ?? null,
            'food_timing' => $data['food_timing'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'sort_order' => $sortOrder,
        ];
    }

    private function lock(Prescription $prescription): Prescription
    {
        return Prescription::lockForUpdate()->findOrFail($prescription->id);
    }

    /**
     * @throws AuthorizationException
     */
    private function assertTreatingDoctor(Prescription $prescription, User $doctor): void
    {
        if (! $doctor->inSameClinic($prescription) || (int) $prescription->doctor_id !== (int) $doctor->id) {
            throw new AuthorizationException('Only the treating doctor can change this prescription.');
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertDraft(Prescription $prescription): void
    {
        if (! $prescription->isDraft()) {
            throw ValidationException::withMessages([
                'status' => ['Only a draft prescription can be changed. Amend a finalized prescription instead.'],
            ]);
        }
    }

    /**
     * One live (draft or final) prescription per consultation; changes to a
     * final one go through amend().
     *
     * @throws ValidationException
     */
    private function assertNoActivePrescription(Consultation $consultation): void
    {
        $active = Prescription::withoutGlobalScope('clinic')
            ->where('consultation_id', $consultation->id)
            ->whereIn('status', [Prescription::STATUS_DRAFT, Prescription::STATUS_FINAL])
            ->exists();

        if ($active) {
            throw ValidationException::withMessages([
                'consultation_id' => ['This consultation already has a prescription. Open it, or amend it if it is finalized.'],
            ]);
        }
    }

    /**
     * Run $callback in a transaction, retrying if two requests race for the
     * same prescription number.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withNumberRetry(callable $callback): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction($callback);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::NUMBER_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }
}

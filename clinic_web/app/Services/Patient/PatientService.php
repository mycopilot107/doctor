<?php

namespace App\Services\Patient;

use App\Enums\PlanFeature;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientDocument;
use App\Models\PatientMedicalHistory;
use App\Services\Subscription\PlanAccessService;
use App\Support\TenantContext;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PatientService
{
    private const UHID_ATTEMPTS = 3;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PlanAccessService $plans,
    ) {}

    /**
     * Search by name, mobile or UHID.
     */
    public function search(?string $term = null, int $perPage = 15): LengthAwarePaginator
    {
        return $this->searchQuery($term)->latest('id')->paginate($perPage)->withQueryString();
    }

    /**
     * Patient list with the web filters applied.
     *
     * @param  array{q?: string|null, gender?: string|null, from?: string|null, to?: string|null}  $filters
     */
    public function filter(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->searchQuery($filters['q'] ?? null)
            ->when(
                in_array($filters['gender'] ?? null, Patient::GENDERS, true),
                fn (Builder $query) => $query->where('gender', $filters['gender']),
            )
            ->when(! empty($filters['from']), fn (Builder $query) => $query->whereDateFrom('created_at', $filters['from']))
            ->when(! empty($filters['to']), fn (Builder $query) => $query->whereDateTo('created_at', $filters['to']))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function searchQuery(?string $term = null): Builder
    {
        $term = trim((string) $term);

        return Patient::query()->when($term !== '', function (Builder $query) use ($term): void {
            $like = '%'.addcslashes($term, '%_\\').'%';

            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('mobile', 'like', $like)
                    ->orWhere('uhid', 'like', $like);
            });
        });
    }

    /**
     * Register a patient with an auto-generated UHID (e.g. C001-00001).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Patient
    {
        $clinicId = $this->tenant->id() ?? throw new RuntimeException('No clinic in the current context.');

        // Soft-deleted rows still occupy the (clinic_id, mobile) unique index —
        // restore that record instead of creating a duplicate identity.
        if (! empty($data['mobile'])) {
            $existing = Patient::withTrashed()
                ->where('clinic_id', $clinicId)
                ->where('mobile', $data['mobile'])
                ->first();

            if ($existing !== null) {
                if ($existing->trashed()) {
                    $this->plans->assertWithinLimit($clinicId, 'patients');

                    $existing->restore();
                    $existing->update(collect($data)->except(['uhid', 'clinic_id', 'mobile'])->all());

                    return $existing->refresh();
                }

                throw ValidationException::withMessages([
                    'mobile' => ['A patient with this mobile number already exists in this clinic.'],
                ]);
            }
        }

        $this->plans->assertWithinLimit($clinicId, 'patients');

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($clinicId, $data): Patient {
                    return Patient::create(array_merge($data, [
                        'clinic_id' => $clinicId,
                        'uhid' => $this->nextUhid($clinicId),
                    ]));
                });
            } catch (UniqueConstraintViolationException $e) {
                // Two registrations raced for the same UHID: retry with a fresh one.
                if ($attempt >= self::UHID_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Patient $patient, array $data): Patient
    {
        // The UHID and clinic are immutable.
        unset($data['uhid'], $data['clinic_id']);

        $patient->update($data);

        return $patient->refresh();
    }

    public function delete(Patient $patient): void
    {
        $patient->delete();
    }

    /**
     * @param  array<string, mixed>  $data  condition_name, status, diagnosed_on?, notes?
     */
    public function addMedicalHistory(Patient $patient, array $data, ?int $recordedBy = null): PatientMedicalHistory
    {
        return $patient->medicalHistories()->create([
            'clinic_id' => $patient->clinic_id,
            'recorded_by' => $recordedBy,
            'condition_name' => $data['condition_name'],
            'status' => $data['status'] ?? 'active',
            'diagnosed_on' => $data['diagnosed_on'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function removeMedicalHistory(PatientMedicalHistory $history): void
    {
        $history->delete();
    }

    /**
     * Adds an allergy; a previously removed entry for the same allergen is
     * restored because (clinic, patient, allergen) is unique.
     *
     * @param  array<string, mixed>  $data  allergen, severity, reaction?, notes?
     */
    public function addAllergy(Patient $patient, array $data): PatientAllergy
    {
        $allergy = PatientAllergy::withTrashed()->firstOrNew([
            'clinic_id' => $patient->clinic_id,
            'patient_id' => $patient->id,
            'allergen' => $data['allergen'],
        ]);

        if ($allergy->trashed()) {
            $allergy->restore();
        }

        $allergy->fill([
            'severity' => $data['severity'] ?? 'moderate',
            'reaction' => $data['reaction'] ?? null,
            'notes' => $data['notes'] ?? null,
        ])->save();

        return $allergy;
    }

    public function removeAllergy(PatientAllergy $allergy): void
    {
        $allergy->delete();
    }

    /**
     * Store an uploaded document on the private disk.
     *
     * @param  array<string, mixed>  $data  title, document_type?, notes?
     */
    public function addDocument(Patient $patient, UploadedFile $file, array $data, ?int $uploadedBy = null): PatientDocument
    {
        $this->plans->assertFeature($patient->clinic_id, PlanFeature::AdvancedClinicFeatures);
        $this->plans->assertCanStore($patient->clinic_id, (int) $file->getSize());

        $path = $file->store("patient-documents/{$patient->clinic_id}/{$patient->id}", 'local');

        return $patient->documents()->create([
            'clinic_id' => $patient->clinic_id,
            'uploaded_by' => $uploadedBy,
            'title' => $data['title'],
            'document_type' => $data['document_type'] ?? null,
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function removeDocument(PatientDocument $document): void
    {
        // Soft delete: the file stays on disk so the record can be recovered.
        $document->delete();
    }

    public function documentDisk(): Filesystem
    {
        return Storage::disk('local');
    }

    private function nextUhid(int $clinicId): string
    {
        // Soft-deleted patients keep their UHID reserved.
        $last = Patient::withTrashed()
            ->where('clinic_id', $clinicId)
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('uhid');

        $next = $last === null ? 1 : ((int) substr($last, (int) strrpos($last, '-') + 1)) + 1;

        return sprintf('C%03d-%05d', $clinicId, $next);
    }
}

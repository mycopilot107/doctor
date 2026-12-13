<?php

namespace App\Services\Consultation;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Services\Appointment\AppointmentService;
use App\Services\Prescription\PrescriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConsultationService
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly PrescriptionService $prescriptions,
    ) {}

    /**
     * Record the consultation for an appointment, optionally with
     * prescription lines, and move the appointment into consultation.
     *
     * @param  array<string, mixed>  $data  chief_complaint, diagnosis, notes,
     *                                      prescriptions[], mark_completed
     *
     * @throws ValidationException
     */
    public function createForAppointment(Appointment $appointment, User $doctor, array $data): Consultation
    {
        return DB::transaction(function () use ($appointment, $doctor, $data): Consultation {
            $appointment = Appointment::lockForUpdate()->findOrFail($appointment->id);

            if ($appointment->status->isFinal()) {
                throw ValidationException::withMessages([
                    'appointment_id' => ['This appointment is already '.strtolower($appointment->status->label()).'.'],
                ]);
            }

            if (Consultation::where('appointment_id', $appointment->id)->exists()) {
                throw ValidationException::withMessages([
                    'appointment_id' => ['A consultation already exists for this appointment.'],
                ]);
            }

            $appointment = $this->appointments->startConsultation($appointment);

            $consultation = Consultation::create([
                'clinic_id' => $appointment->clinic_id,
                'appointment_id' => $appointment->id,
                'patient_id' => $appointment->patient_id,
                'doctor_id' => $doctor->id,
                'chief_complaint' => $data['chief_complaint'] ?? null,
                'diagnosis' => $data['diagnosis'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['prescriptions'] ?? [] as $line) {
                $this->addPrescription($consultation, $line);
            }

            if (! empty($data['mark_completed'])) {
                $this->appointments->transition($appointment, AppointmentStatus::Completed);
            }

            return $consultation->load(['prescriptions.items', 'prescriptionItems']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Consultation $consultation, array $data): Consultation
    {
        return DB::transaction(function () use ($consultation, $data): Consultation {
            $consultation->update(collect($data)->only(['chief_complaint', 'diagnosis', 'notes'])->all());

            if (! empty($data['mark_completed'])) {
                $appointment = $consultation->appointment;

                if ($appointment->status === AppointmentStatus::InConsult) {
                    $this->appointments->transition($appointment, AppointmentStatus::Completed);
                }
            }

            return $consultation->refresh()->load(['prescriptions.items', 'prescriptionItems']);
        });
    }

    /**
     * Add a medicine line to the consultation's draft prescription, creating
     * the draft header on first use. The medicine is entered by the doctor.
     *
     * @param  array<string, mixed>  $data  medicine_name, medicine_id, dosage, frequency, duration, food_timing, instructions
     */
    public function addPrescription(Consultation $consultation, array $data): PrescriptionItem
    {
        $prescription = $this->prescriptions->draftForConsultation($consultation);

        return $this->prescriptions->addItem($prescription, $data, $consultation->doctor);
    }

    public function removePrescription(PrescriptionItem $item, ?User $actor = null): void
    {
        $this->prescriptions->removeItem($item, $actor);
    }
}

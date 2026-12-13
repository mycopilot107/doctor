<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientDocument;
use App\Models\PatientMedicalHistory;
use Illuminate\Http\Request;

/**
 * Patient record for the detail screen: base fields plus clinical context.
 * Documents are metadata only (no file path); download goes through the web
 * document route.
 *
 * @mixin Patient
 */
class PatientDetailResource extends PatientResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'blood_group' => $this->blood_group,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_mobile' => $this->emergency_contact_mobile,
            'medical_histories' => $this->whenLoaded('medicalHistories', fn () => $this->medicalHistories
                ->map(fn (PatientMedicalHistory $history): array => [
                    'id' => $history->id,
                    'condition_name' => $history->condition_name,
                    'status' => $history->status,
                    'diagnosed_on' => $history->diagnosed_on?->toDateString(),
                    'notes' => $history->notes,
                ])->values()),
            'allergies' => $this->whenLoaded('allergies', fn () => $this->allergies
                ->map(fn (PatientAllergy $allergy): array => [
                    'id' => $allergy->id,
                    'allergen' => $allergy->allergen,
                    'severity' => $allergy->severity,
                    'reaction' => $allergy->reaction,
                    'notes' => $allergy->notes,
                ])->values()),
            'recent_appointments' => $this->whenLoaded('recentAppointments', fn () => $this->recentAppointments
                ->map(fn (Appointment $appointment): array => [
                    'id' => $appointment->id,
                    'appointment_date' => $appointment->appointment_date?->toDateString(),
                    'slot_time' => $appointment->slotLabel(),
                    'status' => $appointment->status->value,
                    'token_number' => $appointment->token_number,
                    'doctor_id' => $appointment->doctor_id,
                    'doctor_name' => $appointment->doctor?->name,
                ])->values()),
            'recent_prescriptions' => $this->whenLoaded('recentPrescriptions', fn () => PrescriptionSummaryResource::collection($this->recentPrescriptions)),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents
                ->map(fn (PatientDocument $document): array => [
                    'id' => $document->id,
                    'title' => $document->title,
                    'document_type' => $document->document_type,
                    'created_at' => $document->created_at?->toIso8601String(),
                ])->values()),
        ];
    }
}

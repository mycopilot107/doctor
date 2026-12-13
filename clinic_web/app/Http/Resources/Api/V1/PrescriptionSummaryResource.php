<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Prescription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List-row view of a digital prescription header.
 *
 * @mixin Prescription
 */
class PrescriptionSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prescription_no' => $this->prescription_no,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'patient_id' => $this->patient_id,
            'patient' => new PatientResource($this->whenLoaded('patient')),
            'doctor_id' => $this->doctor_id,
            'doctor_name' => $this->whenLoaded('doctor', fn () => $this->doctor?->name),
            'consultation_id' => $this->consultation_id,
            'diagnosis' => $this->diagnosis,
            'prescribed_at' => $this->prescribed_at?->toIso8601String(),
            'finalized_at' => $this->finalized_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Prescription;
use App\Models\PrescriptionItem;
use Illuminate\Http\Request;

/**
 * Full digital prescription: header, medicine lines and amendment links.
 *
 * @mixin Prescription
 */
class PrescriptionDetailResource extends PrescriptionSummaryResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'symptoms' => $this->symptoms,
            'clinical_notes' => $this->clinical_notes,
            'lab_recommendations' => $this->lab_recommendations,
            'follow_up_date' => $this->follow_up_date?->toDateString(),
            'follow_up_instructions' => $this->follow_up_instructions,
            'doctor_signature_name' => $this->doctor_signature_name,
            'amended_from_id' => $this->amended_from_id,
            'amendment_reason' => $this->amendment_reason,
            'can_edit' => $request->user()?->can('update', $this->resource) ?? false,
            'can_finalize' => $request->user()?->can('finalize', $this->resource) ?? false,
            'items' => $this->whenLoaded('items', fn () => $this->items
                ->map(fn (PrescriptionItem $item): array => [
                    'id' => $item->id,
                    'medicine_id' => $item->medicine_id,
                    'medicine_name' => $item->medicine_name,
                    'dosage' => $item->dosage,
                    'frequency' => $item->frequency,
                    'duration' => $item->duration,
                    'food_timing' => $item->food_timing,
                    'instructions' => $item->instructions,
                ])->values()),
        ];
    }
}

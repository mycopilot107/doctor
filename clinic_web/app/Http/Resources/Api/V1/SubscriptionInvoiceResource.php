<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SubscriptionInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SubscriptionInvoice
 */
class SubscriptionInvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'plan_name' => $this->plan_name,
            'billing_cycle' => $this->billing_cycle,
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'subtotal' => $this->subtotal,
            'credit' => $this->credit,
            'tax' => $this->tax,
            'total' => $this->total,
            'currency' => $this->currency,
            'issued_at' => $this->issued_at?->toIso8601String(),
            'download_url' => route('api.v1.subscription.invoices.download', $this->id),
        ];
    }
}

<?php

namespace App\Models;

use App\Traits\BelongsToClinic;
use Database\Factories\SubscriptionInvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tax invoice the platform issues to a clinic for a paid subscription period.
 * Seller and buyer details are snapshots so old invoices never change.
 */
class SubscriptionInvoice extends Model
{
    /** @use HasFactory<SubscriptionInvoiceFactory> */
    use BelongsToClinic, HasFactory;

    protected $fillable = [
        'clinic_id',
        'subscription_id',
        'transaction_id',
        'invoice_no',
        'plan_name',
        'billing_cycle',
        'description',
        'period_start',
        'period_end',
        'subtotal',
        'credit',
        'tax_percent',
        'tax',
        'total',
        'currency',
        'seller',
        'buyer',
        'issued_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'subtotal' => 'decimal:2',
            'credit' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'seller' => 'array',
            'buyer' => 'array',
            'issued_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'transaction_id');
    }

    public function fileName(): string
    {
        return $this->invoice_no.'.pdf';
    }
}

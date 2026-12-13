<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Notification\NotificationDispatcher;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class InvoiceService
{
    private const NUMBER_ATTEMPTS = 3;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * Next invoice number for the clinic (INV-00001, ...). Call inside a
     * transaction so the lock is held until commit.
     */
    public function generateNumber(int $clinicId): string
    {
        // Soft-deleted invoices keep their number reserved.
        $last = Invoice::withTrashed()
            ->where('clinic_id', $clinicId)
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('invoice_no');

        $next = $last === null ? 1 : ((int) substr($last, (int) strrpos($last, '-') + 1)) + 1;

        return sprintf('INV-%05d', $next);
    }

    /**
     * Next receipt number for the clinic (RCP-00001, ...). Call inside a
     * transaction so the lock is held until commit.
     */
    public function generateReceiptNumber(int $clinicId): string
    {
        $last = Invoice::withTrashed()
            ->where('clinic_id', $clinicId)
            ->whereNotNull('receipt_no')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('receipt_no');

        $next = $last === null ? 1 : ((int) substr($last, (int) strrpos($last, '-') + 1)) + 1;

        return sprintf('RCP-%05d', $next);
    }

    private function generatePaymentNumber(int $clinicId): string
    {
        $last = Payment::withTrashed()
            ->where('clinic_id', $clinicId)
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('payment_no');

        $next = $last === null ? 1 : ((int) substr($last, (int) strrpos($last, '-') + 1)) + 1;

        return sprintf('PAY-%05d', $next);
    }

    /**
     * @param  array<string, mixed>  $data  patient_id, appointment_id?, items[],
     *                                      discount?, tax_percent?, notes?, status? (draft|unpaid)
     */
    public function create(array $data): Invoice
    {
        $clinicId = $this->tenant->id() ?? throw new RuntimeException('No clinic in the current context.');

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($clinicId, $data): Invoice {
                    $appointmentId = $data['appointment_id'] ?? null;
                    $patientId = $data['patient_id'] ?? null;

                    if ($appointmentId !== null) {
                        // An invoice for a visit always bills that visit's patient.
                        $patientId = Appointment::findOrFail($appointmentId)->patient_id;
                    }

                    $totals = $this->totals(
                        $data['items'],
                        (float) ($data['tax_percent'] ?? 0),
                        (float) ($data['discount'] ?? 0),
                    );

                    $invoice = Invoice::create([
                        'clinic_id' => $clinicId,
                        'patient_id' => $patientId,
                        'appointment_id' => $appointmentId,
                        'invoice_no' => $this->generateNumber($clinicId),
                        'subtotal' => $totals['subtotal'],
                        'discount' => $totals['discount'],
                        'tax_percent' => (float) ($data['tax_percent'] ?? 0),
                        'tax' => $totals['tax'],
                        'total' => $totals['total'],
                        'amount_paid' => 0,
                        'balance_due' => $totals['total'],
                        'status' => ($data['status'] ?? 'unpaid') === 'draft'
                            ? InvoiceStatus::Draft
                            : InvoiceStatus::Unpaid,
                        'notes' => $data['notes'] ?? null,
                    ]);

                    $this->syncItems($invoice, $data['items']);

                    return $invoice->load('items');
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::NUMBER_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Replace the items and recompute totals (draft / unpaid invoices only).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Invoice $invoice, array $data): Invoice
    {
        $this->assertEditable($invoice);

        return DB::transaction(function () use ($invoice, $data): Invoice {
            $totals = $this->totals(
                $data['items'],
                (float) ($data['tax_percent'] ?? 0),
                (float) ($data['discount'] ?? 0),
            );

            $invoice->update([
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'tax_percent' => (float) ($data['tax_percent'] ?? 0),
                'tax' => $totals['tax'],
                'total' => $totals['total'],
                'balance_due' => bcsub($totals['total'], (string) $invoice->amount_paid, 2),
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->items()->delete();
            $this->syncItems($invoice, $data['items']);

            return $invoice->refresh()->load('items');
        });
    }

    /**
     * Draft -> Unpaid.
     */
    public function issue(Invoice $invoice): Invoice
    {
        if ($invoice->status !== InvoiceStatus::Draft) {
            throw ValidationException::withMessages(['status' => ['Only draft invoices can be issued.']]);
        }

        $invoice->update(['status' => InvoiceStatus::Unpaid]);

        return $invoice;
    }

    /**
     * Settle the invoice in full: issues the receipt number and records a
     * Payment row for the chosen method.
     */
    public function markPaid(Invoice $invoice, string $paymentMethod): Invoice
    {
        return DB::transaction(function () use ($invoice, $paymentMethod): Invoice {
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if (! $locked->status->isEditable()) {
                throw ValidationException::withMessages([
                    'status' => ['This invoice is '.strtolower($locked->status->label()).' and cannot be paid.'],
                ]);
            }

            $paidAt = now();
            $method = PaymentMethod::query()->where('code', $paymentMethod)->where('is_active', true)->first();

            $locked->update([
                'status' => InvoiceStatus::Paid,
                'receipt_no' => $this->generateReceiptNumber($locked->clinic_id),
                'payment_method' => $paymentMethod,
                'payment_method_id' => $method?->id,
                'amount_paid' => $locked->total,
                'balance_due' => 0,
                'paid_at' => $paidAt,
            ]);

            Payment::create([
                'clinic_id' => $locked->clinic_id,
                'invoice_id' => $locked->id,
                'patient_id' => $locked->patient_id,
                'payment_method_id' => $method?->id,
                'received_by' => $this->tenant->actor()?->id,
                'payment_no' => $this->generatePaymentNumber($locked->clinic_id),
                'amount' => $locked->total,
                'currency' => $locked->clinic?->currency ?? 'INR',
                'status' => 'completed',
                'reference_no' => $locked->receipt_no,
                'paid_at' => $paidAt,
            ]);

            $this->notifications->paymentReceived($locked);

            return $locked;
        });
    }

    public function cancel(Invoice $invoice): Invoice
    {
        $this->assertEditable($invoice);

        $invoice->update(['status' => InvoiceStatus::Cancelled]);

        return $invoice;
    }

    /**
     * total = subtotal - discount + tax, where tax applies to the discounted
     * amount. The discount can never exceed the subtotal.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{subtotal: string, discount: string, tax: string, total: string}
     */
    public function totals(array $items, float $taxPercent, float $discount = 0): array
    {
        $subtotal = 0;

        foreach ($items as $item) {
            $subtotal += ((int) $item['qty']) * $this->toPaise($item['amount']);
        }

        $discountPaise = min(max($this->toPaise($discount), 0), $subtotal);
        $taxable = $subtotal - $discountPaise;
        $tax = (int) round($taxable * $taxPercent / 100);

        return [
            'subtotal' => $this->fromPaise($subtotal),
            'discount' => $this->fromPaise($discountPaise),
            'tax' => $this->fromPaise($tax),
            'total' => $this->fromPaise($taxable + $tax),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(Invoice $invoice, array $items): void
    {
        foreach ($items as $item) {
            $invoice->items()->create([
                'clinic_id' => $invoice->clinic_id,
                'description' => $item['description'],
                'qty' => (int) $item['qty'],
                'amount' => $item['amount'],
            ]);
        }
    }

    private function assertEditable(Invoice $invoice): void
    {
        if (! $invoice->status->isEditable()) {
            throw ValidationException::withMessages([
                'status' => ['A '.strtolower($invoice->status->label()).' invoice can no longer be changed.'],
            ]);
        }
    }

    private function toPaise(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fromPaise(int $paise): string
    {
        return number_format($paise / 100, 2, '.', '');
    }
}

<?php

namespace App\Http\Controllers\Clinic;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\MarkInvoicePaidRequest;
use App\Http\Requests\Clinic\StoreInvoiceRequest;
use App\Http\Requests\Clinic\UpdateInvoiceRequest;
use App\Models\Appointment;
use App\Models\Clinic;
use App\Models\Invoice;
use App\Models\Patient;
use App\Services\Billing\InvoiceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Invoice::class);

        $outstanding = $request->boolean('outstanding');
        $status = $outstanding ? InvoiceStatus::Unpaid->value : $request->query('status');
        $search = trim((string) $request->query('q'));
        $from = $request->query('from');
        $to = $request->query('to');

        $invoices = Invoice::query()
            ->with('patient')
            ->when(InvoiceStatus::tryFrom((string) $status) !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($outstanding, fn (Builder $query) => $query->where('balance_due', '>', 0))
            ->when($from, fn (Builder $query) => $query->whereDateFrom('created_at', $from))
            ->when($to, fn (Builder $query) => $query->whereDateTo('created_at', $to))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn (Builder $inner) => $inner
                    ->where('invoice_no', 'like', $like)
                    ->orWhereHas('patient', fn (Builder $patient) => $patient
                        ->where('name', 'like', $like)
                        ->orWhere('mobile', 'like', $like)));
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('clinic.invoices.index', [
            'invoices' => $invoices,
            'statuses' => InvoiceStatus::cases(),
            'status' => $status,
            'search' => $search,
            'outstanding' => $outstanding,
            'from' => $from,
            'to' => $to,
            'outstandingTotal' => Invoice::query()->where('status', InvoiceStatus::Unpaid->value)->sum('balance_due'),
        ]);
    }

    /**
     * Optionally pre-filled from a visit (?appointment_id=) or a patient (?patient_id=).
     */
    public function create(Request $request): View
    {
        $this->authorize('create', Invoice::class);

        $appointment = $request->filled('appointment_id')
            ? Appointment::with(['patient', 'doctor.doctorProfile'])->findOrFail($request->query('appointment_id'))
            : null;

        $clinic = Clinic::findOrFail($request->user()->clinic_id);
        $doctorFee = $appointment?->doctor?->doctorProfile?->consultation_fee;

        return view('clinic.invoices.create', [
            'invoice' => new Invoice([
                'patient_id' => $appointment?->patient_id ?? $request->query('patient_id'),
                'appointment_id' => $appointment?->id,
            ]),
            'appointment' => $appointment,
            'patients' => Patient::orderBy('name')->limit(500)->get(['id', 'uhid', 'name', 'mobile']),
            'defaultTaxPercent' => $clinic->effectiveTaxPercent(),
            'consultationFee' => $doctorFee ?? $clinic->default_consultation_fee,
        ]);
    }

    public function store(StoreInvoiceRequest $request): RedirectResponse
    {
        $this->authorize('create', Invoice::class);

        $invoice = $this->invoices->create($request->validated());

        return redirect()
            ->route('clinic.invoices.show', $invoice)
            ->with('status', "Invoice {$invoice->invoice_no} created.");
    }

    public function show(Invoice $invoice): View
    {
        $this->authorize('view', $invoice);

        $invoice->load(['patient', 'items', 'appointment.doctor', 'payments.paymentMethod']);

        return view('clinic.invoices.show', [
            'invoice' => $invoice,
            'clinic' => Clinic::findOrFail($invoice->clinic_id),
            'paymentMethods' => Invoice::PAYMENT_METHODS,
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        $this->authorize('update', $invoice);

        $invoice->load(['patient', 'items']);

        return view('clinic.invoices.edit', [
            'invoice' => $invoice,
            'consultationFee' => Clinic::findOrFail($invoice->clinic_id)->default_consultation_fee,
        ]);
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        $this->invoices->update($invoice, $request->validated());

        return redirect()
            ->route('clinic.invoices.show', $invoice)
            ->with('status', 'Invoice updated.');
    }

    public function issue(Invoice $invoice): RedirectResponse
    {
        $this->authorize('update', $invoice);

        $this->invoices->issue($invoice);

        return back()->with('status', 'Invoice issued.');
    }

    public function pay(MarkInvoicePaidRequest $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('pay', $invoice);

        $this->invoices->markPaid($invoice, $request->validated('payment_method'));

        return back()->with('status', 'Invoice marked as paid.');
    }

    public function cancel(Invoice $invoice): RedirectResponse
    {
        $this->authorize('cancel', $invoice);

        $this->invoices->cancel($invoice);

        return back()->with('status', 'Invoice cancelled.');
    }
}

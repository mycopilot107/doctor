<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\MarkInvoicePaidRequest;
use App\Http\Requests\Clinic\StoreInvoiceRequest;
use App\Http\Requests\Clinic\UpdateInvoiceRequest;
use App\Http\Resources\Api\V1\InvoiceResource;
use App\Models\Invoice;
use App\Services\Billing\InvoiceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Invoice::class);

        $status = $request->query('status');

        $invoices = Invoice::query()
            ->with('patient')
            ->when(InvoiceStatus::tryFrom((string) $status) !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($request->filled('patient_id'), fn (Builder $query) => $query->where('patient_id', $request->query('patient_id')))
            ->latest('id')
            ->paginate(max(1, min((int) $request->query('per_page', 20), 100)));

        return InvoiceResource::collection($invoices);
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        $this->authorize('create', Invoice::class);

        $invoice = $this->invoices->create($request->validated());

        return (new InvoiceResource($invoice->load('patient')))->response()->setStatusCode(201);
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        $this->authorize('view', $invoice);

        return new InvoiceResource($invoice->load(['patient', 'items']));
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        $this->authorize('update', $invoice);

        return new InvoiceResource($this->invoices->update($invoice, $request->validated())->load('patient'));
    }

    public function issue(Invoice $invoice): InvoiceResource
    {
        $this->authorize('update', $invoice);

        return new InvoiceResource($this->invoices->issue($invoice)->load(['patient', 'items']));
    }

    public function pay(MarkInvoicePaidRequest $request, Invoice $invoice): InvoiceResource
    {
        $this->authorize('pay', $invoice);

        $invoice = $this->invoices->markPaid($invoice, $request->validated('payment_method'));

        return new InvoiceResource($invoice->load(['patient', 'items']));
    }

    public function cancel(Invoice $invoice): InvoiceResource
    {
        $this->authorize('cancel', $invoice);

        return new InvoiceResource($this->invoices->cancel($invoice)->load(['patient', 'items']));
    }
}

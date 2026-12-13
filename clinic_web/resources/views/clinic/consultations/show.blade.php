@extends('layouts.clinic')

@section('title', 'Consultation')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">Consultation</h2>
        <div class="d-flex gap-2">
            @can('update', $consultation)
                <a href="{{ route('clinic.consultations.edit', $consultation) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
            @endcan
            <a href="{{ route('clinic.appointments.show', $consultation->appointment) }}" class="btn btn-outline-secondary btn-sm">Appointment</a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Patient</dt>
                <dd class="col-sm-9">{{ $consultation->patient?->name }} <code>{{ $consultation->patient?->uhid }}</code></dd>
                <dt class="col-sm-3">Doctor</dt><dd class="col-sm-9">{{ $consultation->doctor?->name }}</dd>
                <dt class="col-sm-3">Date</dt><dd class="col-sm-9">{{ $consultation->created_at->format('d M Y H:i') }}</dd>
                <dt class="col-sm-3">Chief complaint</dt><dd class="col-sm-9">{!! nl2br(e($consultation->chief_complaint ?? '-')) !!}</dd>
                <dt class="col-sm-3">Diagnosis</dt><dd class="col-sm-9">{!! nl2br(e($consultation->diagnosis ?? '-')) !!}</dd>
                <dt class="col-sm-3">Notes</dt><dd class="col-sm-9">{!! nl2br(e($consultation->notes ?? '-')) !!}</dd>
            </dl>
        </div>
    </div>

    @if (auth()->user()->hasPermission('prescriptions.view'))
        @php($currentPrescription = $consultation->prescriptions)
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-semibold">
                    Prescription
                    @if ($currentPrescription)
                        <span class="text-secondary small">{{ $currentPrescription->prescription_no }}</span>
                        <span class="badge text-bg-{{ $currentPrescription->statusBadgeClass() }}">{{ $currentPrescription->statusLabel() }}</span>
                    @endif
                </span>
                <div class="d-flex gap-2">
                    @if ($currentPrescription)
                        <a href="{{ route('clinic.prescriptions.show', $currentPrescription) }}" class="btn btn-outline-primary btn-sm">Open digital prescription</a>
                        @can('downloadPdf', $currentPrescription)
                            <a href="{{ route('clinic.prescriptions.pdf', $currentPrescription) }}" class="btn btn-outline-secondary btn-sm">PDF</a>
                        @endcan
                    @else
                        @can('create', \App\Models\Prescription::class)
                            @if ($consultation->doctor_id === auth()->id())
                                <a href="{{ route('clinic.prescriptions.create', ['consultation_id' => $consultation->id]) }}" class="btn btn-outline-primary btn-sm">Create digital prescription</a>
                            @endif
                        @endcan
                    @endif
                </div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Food timing</th><th>Instructions</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse ($consultation->prescriptionItems as $prescription)
                            <tr>
                                <td class="fw-semibold">{{ $prescription->medicine_name }}</td>
                                <td>{{ $prescription->dosage ?? '-' }}</td>
                                <td>{{ $prescription->frequency ?? '-' }}</td>
                                <td>{{ $prescription->duration ?? '-' }}</td>
                                <td>{{ $prescription->foodTimingLabel() ?? '-' }}</td>
                                <td>{{ $prescription->instructions ?? '-' }}</td>
                                <td class="text-end">
                                    @can('delete', $prescription->prescription)
                                        <form method="POST" action="{{ route('clinic.prescription-items.destroy', $prescription) }}"
                                              data-confirm="Remove this medicine from the prescription?" data-confirm-title="Remove medicine" data-confirm-button="Remove">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-outline-danger btn-sm">Remove</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-secondary py-3">No medicines prescribed.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @can('createFor', [\App\Models\Prescription::class, $consultation])
                <form method="POST" action="{{ route('clinic.consultations.prescriptions.store', $consultation) }}"
                      class="card-body border-top">
                    @csrf
                    @include('clinic.consultations._prescription_row', ['i' => 0, 'line' => [], 'flat' => true])
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="small text-secondary">Prescription content is entered and approved by the treating doctor. This system does not generate medical advice.</span>
                        <button class="btn btn-primary btn-sm">Add</button>
                    </div>
                </form>
            @endcan
        </div>
    @endif
@endsection

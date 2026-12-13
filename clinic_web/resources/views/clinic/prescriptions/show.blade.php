@extends('layouts.clinic')

@section('title', $prescription->prescription_no)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h2 class="h4 mb-0">
            Prescription {{ $prescription->prescription_no }}
            <span class="badge text-bg-{{ $prescription->statusBadgeClass() }}">{{ $prescription->statusLabel() }}</span>
        </h2>
        <div class="d-flex flex-wrap gap-2">
            @can('update', $prescription)
                <a href="{{ route('clinic.prescriptions.edit', $prescription) }}" class="btn btn-outline-secondary btn-sm">Edit draft</a>
            @endcan
            @can('amend', $prescription)
                <a href="{{ route('clinic.prescriptions.amend', $prescription) }}" class="btn btn-outline-warning btn-sm">Amend</a>
            @endcan
            @can('downloadPdf', $prescription)
                <a href="{{ route('clinic.prescriptions.pdf', $prescription) }}" class="btn btn-outline-primary btn-sm">Download PDF</a>
                <a href="{{ route('clinic.prescriptions.print', $prescription) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">Print</a>
            @endcan
            @if ($prescription->consultation)
                <a href="{{ route('clinic.consultations.show', $prescription->consultation) }}" class="btn btn-outline-secondary btn-sm">Consultation</a>
            @endif
        </div>
    </div>

    @if ($prescription->isAmended() && $prescription->amendments->isNotEmpty())
        <div class="alert alert-secondary">
            This prescription was amended. Current version:
            @foreach ($prescription->amendments as $amendment)
                <a href="{{ route('clinic.prescriptions.show', $amendment) }}">{{ $amendment->prescription_no }}</a>@unless ($loop->last), @endunless
            @endforeach
        </div>
    @endif

    @if ($prescription->amendedFrom)
        <div class="alert alert-warning">
            Amends <a href="{{ route('clinic.prescriptions.show', $prescription->amendedFrom) }}">{{ $prescription->amendedFrom->prescription_no }}</a>.
            <strong>Reason:</strong> {{ $prescription->amendment_reason }}
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Patient</dt>
                <dd class="col-sm-9">
                    @can('view', $prescription->patient)
                        <a href="{{ route('clinic.patients.show', $prescription->patient) }}">{{ $prescription->patient?->name }}</a>
                    @else
                        {{ $prescription->patient?->name }}
                    @endcan
                    <code>{{ $prescription->patient?->uhid }}</code>
                </dd>
                <dt class="col-sm-3">Doctor</dt>
                <dd class="col-sm-9">
                    {{ $prescription->doctor?->name }}
                    @if ($prescription->doctorProfile)
                        <span class="text-secondary small">
                            {{ $prescription->doctorProfile->qualification }}
                            @if ($prescription->doctorProfile->registration_no) · Reg. No {{ $prescription->doctorProfile->registration_no }} @endif
                        </span>
                    @endif
                </dd>
                <dt class="col-sm-3">Date</dt>
                <dd class="col-sm-9">{{ ($prescription->prescribed_at ?? $prescription->created_at)->format('d M Y H:i') }}</dd>
                <dt class="col-sm-3">Symptoms</dt><dd class="col-sm-9">{!! nl2br(e($prescription->symptoms ?? '-')) !!}</dd>
                <dt class="col-sm-3">Diagnosis</dt><dd class="col-sm-9">{!! nl2br(e($prescription->diagnosis ?? '-')) !!}</dd>
                <dt class="col-sm-3">Clinical notes</dt><dd class="col-sm-9">{!! nl2br(e($prescription->clinical_notes ?? '-')) !!}</dd>
                <dt class="col-sm-3">Lab recommendations</dt><dd class="col-sm-9">{!! nl2br(e($prescription->lab_recommendations ?? '-')) !!}</dd>
                <dt class="col-sm-3">Follow-up</dt>
                <dd class="col-sm-9">
                    {{ $prescription->follow_up_date?->format('d M Y') ?? '-' }}
                    @if (filled($prescription->follow_up_instructions))
                        <div>{!! nl2br(e($prescription->follow_up_instructions)) !!}</div>
                    @endif
                </dd>
                @if ($prescription->finalized_at)
                    <dt class="col-sm-3">Signed</dt>
                    <dd class="col-sm-9">{{ $prescription->doctor_signature_name }} · {{ $prescription->finalized_at->format('d M Y H:i') }}</dd>
                @endif
            </dl>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">Medicines</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Food timing</th><th>Instructions</th></tr>
                </thead>
                <tbody>
                    @forelse ($prescription->items as $item)
                        <tr>
                            <td class="fw-semibold">{{ $item->medicine_name }}</td>
                            <td>{{ $item->dosage ?? '-' }}</td>
                            <td>{{ $item->frequency ?? '-' }}</td>
                            <td>{{ $item->duration ?? '-' }}</td>
                            <td>{{ $item->foodTimingLabel() ?? '-' }}</td>
                            <td>{{ $item->instructions ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-3">No medicines entered.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('finalize', $prescription)
        <form method="POST" action="{{ route('clinic.prescriptions.finalize', $prescription) }}" class="card border-0 shadow-sm mb-4">
            @csrf
            <div class="card-header bg-white fw-semibold">Finalize</div>
            <div class="card-body">
                <p class="small text-secondary">Finalizing signs the prescription with your name. It can no longer be edited, only amended.</p>
                @include('clinic.prescriptions._confirm')
            </div>
            <div class="card-footer bg-white"><button class="btn btn-primary btn-sm">Finalize prescription</button></div>
        </form>
    @endcan

    @can('share', $prescription)
        <form method="POST" action="{{ route('clinic.prescriptions.share', $prescription) }}" class="card border-0 shadow-sm mb-4">
            @csrf
            <div class="card-header bg-white fw-semibold">Share by email</div>
            <div class="card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-md-6">
                        <label for="share_email" class="form-label">Email address</label>
                        <input type="email" id="share_email" name="email" value="{{ old('email') }}"
                               class="form-control @error('email') is-invalid @enderror"
                               placeholder="{{ $prescription->patient?->email ?? 'Recipient email' }}">
                        <div class="form-text">
                            @if ($prescription->patient?->email)
                                Leave blank to send to the patient's email on file.
                            @else
                                The patient has no email on file; enter an authorized recipient.
                            @endif
                        </div>
                        @error('email') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-auto"><button class="btn btn-outline-primary">Send PDF</button></div>
                </div>
            </div>
        </form>
    @endcan

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">Audit timeline</div>
        <ul class="list-group list-group-flush">
            @forelse ($prescription->audits as $audit)
                <li class="list-group-item">
                    <div class="d-flex justify-content-between">
                        <span><strong>{{ $audit->actionLabel() }}</strong> by {{ $audit->user?->name }}</span>
                        <span class="small text-secondary">{{ $audit->created_at->format('d M Y H:i') }}</span>
                    </div>
                    @if ($audit->note)
                        <div class="small text-secondary">{{ $audit->note }}</div>
                    @endif
                </li>
            @empty
                <li class="list-group-item text-secondary">No activity recorded.</li>
            @endforelse
        </ul>
    </div>

    <p class="small text-secondary">
        Prescription content is entered and approved by the treating doctor. This system does not generate medical advice.
    </p>
@endsection

@extends('layouts.clinic')

@section('title', $patient->name)

@section('content')
    @php
        $tabs = ['overview' => 'Overview', 'history' => 'Medical History', 'allergies' => 'Allergies', 'documents' => 'Documents', 'visits' => 'Visits'];
        $canViewConsent = auth()->user()->hasPermission('consent.view');
        $canManageConsent = auth()->user()->hasPermission('consent.manage');
        if ($canViewConsent) {
            $tabs['messaging'] = 'Messaging';
        }
        $activeTab = array_key_exists($tab, $tabs) ? $tab : 'overview';
        $severityBadge = ['mild' => 'info', 'moderate' => 'warning', 'severe' => 'danger'];
        $historyBadge = ['active' => 'warning', 'resolved' => 'success', 'chronic' => 'danger'];
        $canEdit = auth()->user()->can('update', $patient);
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h2 class="h4 mb-1">{{ $patient->name }}</h2>
            <code>{{ $patient->uhid }}</code>
            @if ($allergies->contains('severity', 'severe'))
                <span class="badge text-bg-danger ms-1">Severe allergy</span>
            @endif
        </div>
        <div class="d-flex gap-2">
            @can('update', $patient)
                <a href="{{ route('clinic.patients.edit', $patient) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
            @endcan
            @can('create', \App\Models\Appointment::class)
                <a href="{{ route('clinic.appointments.create', ['patient_id' => $patient->id]) }}" class="btn btn-primary btn-sm">Book appointment</a>
            @endcan
            @can('create', \App\Models\Invoice::class)
                <a href="{{ route('clinic.invoices.create', ['patient_id' => $patient->id]) }}" class="btn btn-outline-primary btn-sm">New invoice</a>
            @endcan
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="patientTabs" role="tablist">
        @foreach ($tabs as $key => $label)
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $activeTab === $key ? 'active' : '' }}" id="tab-{{ $key }}" data-bs-toggle="tab"
                        data-bs-target="#pane-{{ $key }}" type="button" role="tab" aria-controls="pane-{{ $key }}"
                        aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}">{{ $label }}</button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        {{-- Overview --}}
        <div class="tab-pane fade {{ $activeTab === 'overview' ? 'show active' : '' }}" id="pane-overview" role="tabpanel" aria-labelledby="tab-overview">
            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white fw-semibold">Details</div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">Mobile</dt><dd class="col-sm-8">{{ $patient->mobile }}</dd>
                                <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $patient->email ?? '-' }}</dd>
                                <dt class="col-sm-4">Date of birth</dt>
                                <dd class="col-sm-8">{{ $patient->dob?->format('d M Y') ?? '-' }}@if ($patient->age !== null) ({{ $patient->age }} yrs)@endif</dd>
                                <dt class="col-sm-4">Gender</dt><dd class="col-sm-8">{{ $patient->gender ? ucfirst($patient->gender) : '-' }}</dd>
                                <dt class="col-sm-4">Blood group</dt><dd class="col-sm-8">{{ $patient->blood_group ?? '-' }}</dd>
                                <dt class="col-sm-4">Address</dt><dd class="col-sm-8">{{ $patient->address ?? '-' }}</dd>
                                <dt class="col-sm-4">Registered</dt><dd class="col-sm-8">{{ $patient->created_at->format('d M Y') }}</dd>
                            </dl>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm mb-3">
                        <div class="card-header bg-white fw-semibold">Emergency contact</div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">Name</dt><dd class="col-sm-8">{{ $patient->emergency_contact_name ?? '-' }}</dd>
                                <dt class="col-sm-4">Mobile</dt><dd class="col-sm-8">{{ $patient->emergency_contact_mobile ?? '-' }}</dd>
                            </dl>
                        </div>
                    </div>
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white fw-semibold">ID proof &amp; notes</div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">ID proof</dt>
                                <dd class="col-sm-8">
                                    {{ $patient->id_proof_type ? (\App\Models\Patient::ID_PROOF_TYPES[$patient->id_proof_type] ?? $patient->id_proof_type) : '-' }}
                                    {{ $patient->id_proof_number }}
                                </dd>
                                <dt class="col-sm-4">Notes</dt><dd class="col-sm-8">{!! nl2br(e($patient->notes ?? '-')) !!}</dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Medical history --}}
        <div class="tab-pane fade {{ $activeTab === 'history' ? 'show active' : '' }}" id="pane-history" role="tabpanel" aria-labelledby="tab-history">
            <div class="card border-0 shadow-sm">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Condition</th><th>Status</th><th>Diagnosed</th><th>Notes</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($histories as $history)
                                <tr>
                                    <td class="fw-semibold">{{ $history->condition_name }}</td>
                                    <td><span class="badge text-bg-{{ $historyBadge[$history->status] ?? 'secondary' }}">{{ ucfirst($history->status) }}</span></td>
                                    <td>{{ $history->diagnosed_on?->format('d M Y') ?? '-' }}</td>
                                    <td class="small">{{ $history->notes ?? '-' }}</td>
                                    <td class="text-end">
                                        @if ($canEdit)
                                            <form method="POST" action="{{ route('clinic.patients.histories.destroy', [$patient, $history]) }}"
                                                  data-confirm="Remove &quot;{{ $history->condition_name }}&quot; from the medical history?"
                                                  data-confirm-title="Remove entry" data-confirm-button="Remove">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-outline-danger btn-sm">Remove</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-3">No medical history recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($canEdit)
                    <form method="POST" action="{{ route('clinic.patients.histories.store', $patient) }}" class="card-body border-top">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-3"><input type="text" name="condition_name" class="form-control" placeholder="Condition" required></div>
                            <div class="col-md-2">
                                <select name="status" class="form-select">
                                    @foreach (['active', 'chronic', 'resolved'] as $status)
                                        <option value="{{ $status }}">{{ ucfirst($status) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2"><input type="date" name="diagnosed_on" max="{{ today()->toDateString() }}" class="form-control" title="Diagnosed on"></div>
                            <div class="col-md-4"><input type="text" name="notes" class="form-control" placeholder="Notes"></div>
                            <div class="col-md-1"><button class="btn btn-primary w-100">Add</button></div>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        {{-- Allergies --}}
        <div class="tab-pane fade {{ $activeTab === 'allergies' ? 'show active' : '' }}" id="pane-allergies" role="tabpanel" aria-labelledby="tab-allergies">
            <div class="card border-0 shadow-sm">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Allergen</th><th>Severity</th><th>Reaction</th><th>Notes</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($allergies as $allergy)
                                <tr>
                                    <td class="fw-semibold">{{ $allergy->allergen }}</td>
                                    <td><span class="badge text-bg-{{ $severityBadge[$allergy->severity] ?? 'secondary' }}">{{ ucfirst($allergy->severity) }}</span></td>
                                    <td>{{ $allergy->reaction ?? '-' }}</td>
                                    <td class="small">{{ $allergy->notes ?? '-' }}</td>
                                    <td class="text-end">
                                        @if ($canEdit)
                                            <form method="POST" action="{{ route('clinic.patients.allergies.destroy', [$patient, $allergy]) }}"
                                                  data-confirm="Remove the {{ $allergy->allergen }} allergy?"
                                                  data-confirm-title="Remove allergy" data-confirm-button="Remove">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-outline-danger btn-sm">Remove</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-3">No known allergies.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($canEdit)
                    <form method="POST" action="{{ route('clinic.patients.allergies.store', $patient) }}" class="card-body border-top">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-3"><input type="text" name="allergen" class="form-control" placeholder="Allergen" required></div>
                            <div class="col-md-2">
                                <select name="severity" class="form-select">
                                    @foreach (['mild', 'moderate', 'severe'] as $severity)
                                        <option value="{{ $severity }}" @selected($severity === 'moderate')>{{ ucfirst($severity) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3"><input type="text" name="reaction" class="form-control" placeholder="Reaction"></div>
                            <div class="col-md-3"><input type="text" name="notes" class="form-control" placeholder="Notes"></div>
                            <div class="col-md-1"><button class="btn btn-primary w-100">Add</button></div>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        {{-- Documents --}}
        <div class="tab-pane fade {{ $activeTab === 'documents' ? 'show active' : '' }}" id="pane-documents" role="tabpanel" aria-labelledby="tab-documents">
            <div class="card border-0 shadow-sm">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th>Title</th><th>Type</th><th>Size</th><th>Uploaded</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($documents as $document)
                                <tr>
                                    <td class="fw-semibold">{{ $document->title }}</td>
                                    <td>{{ $document->document_type ?? '-' }}</td>
                                    <td>{{ $document->file_size ? number_format($document->file_size / 1024, 0).' KB' : '-' }}</td>
                                    <td class="small text-secondary">
                                        {{ $document->created_at->format('d M Y') }}
                                        @if ($document->uploader) by {{ $document->uploader->name }} @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('clinic.patients.documents.show', [$patient, $document]) }}" class="btn btn-outline-secondary btn-sm">Download</a>
                                        @if ($canEdit)
                                            <form method="POST" action="{{ route('clinic.patients.documents.destroy', [$patient, $document]) }}" class="d-inline"
                                                  data-confirm="Remove &quot;{{ $document->title }}&quot;?"
                                                  data-confirm-title="Remove document" data-confirm-button="Remove">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-outline-danger btn-sm">Remove</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-3">No documents uploaded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($canEdit)
                    <form method="POST" action="{{ route('clinic.patients.documents.store', $patient) }}" enctype="multipart/form-data" class="card-body border-top">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-3"><input type="text" name="title" class="form-control" placeholder="Title" required></div>
                            <div class="col-md-2"><input type="text" name="document_type" class="form-control" placeholder="Type (e.g. Lab report)"></div>
                            <div class="col-md-4">
                                <input type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" required>
                            </div>
                            <div class="col-md-2"><input type="text" name="notes" class="form-control" placeholder="Notes"></div>
                            <div class="col-md-1"><button class="btn btn-primary w-100">Upload</button></div>
                        </div>
                        <div class="form-text">PDF, image or Word file up to 5 MB.</div>
                    </form>
                @endif
            </div>
        </div>

        {{-- Visits --}}
        <div class="tab-pane fade {{ $activeTab === 'visits' ? 'show active' : '' }}" id="pane-visits" role="tabpanel" aria-labelledby="tab-visits">
            @if (auth()->user()->hasPermission('appointments.view'))
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-header bg-white fw-semibold">Appointments</div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th>Date</th><th>Token</th><th>Doctor</th><th>Diagnosis</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                @forelse ($appointments as $appointment)
                                    <tr>
                                        <td>{{ $appointment->appointment_date->format('d M Y') }}</td>
                                        <td>#{{ $appointment->token_number }}</td>
                                        <td>{{ $appointment->doctor?->name }}</td>
                                        <td class="small">{{ \Illuminate\Support\Str::limit($appointment->consultation?->diagnosis ?? '-', 50) }}</td>
                                        <td><span class="badge text-bg-{{ $appointment->status->badgeClass() }}">{{ $appointment->status->label() }}</span></td>
                                        <td class="text-end"><a href="{{ route('clinic.appointments.show', $appointment) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-secondary py-3">No appointments yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (auth()->user()->hasPermission('billing.view'))
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-semibold">Invoices</div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th>Invoice</th><th>Date</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                @forelse ($invoices as $invoice)
                                    <tr>
                                        <td>{{ $invoice->invoice_no }}</td>
                                        <td>{{ $invoice->created_at->format('d M Y') }}</td>
                                        <td class="text-end">₹{{ number_format($invoice->total, 2) }}</td>
                                        <td><span class="badge text-bg-{{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span></td>
                                        <td class="text-end"><a href="{{ route('clinic.invoices.show', $invoice) }}" class="btn btn-outline-secondary btn-sm">View</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-secondary py-3">No invoices yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        {{-- Messaging consent --}}
        @if ($canViewConsent)
            <div class="tab-pane fade {{ $activeTab === 'messaging' ? 'show active' : '' }}" id="pane-messaging" role="tabpanel" aria-labelledby="tab-messaging">
                <div class="row g-3">
                    <div class="col-lg-5">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white fw-semibold">WhatsApp consent</div>
                            <div class="card-body">
                                <p class="mb-2">
                                    Status:
                                    <span class="badge text-bg-{{ $patient->whatsapp_consent_status->badgeClass() }}">{{ $patient->whatsapp_consent_status->label() }}</span>
                                    @if ($patient->whatsapp_consent_at)
                                        <span class="small text-secondary ms-1">since {{ $patient->whatsapp_consent_at->format('d M Y, h:i A') }}</span>
                                    @endif
                                </p>
                                <p class="small text-secondary">
                                    Appointment, follow-up and receipt messages are sent on WhatsApp only after the patient has opted in.
                                    Messages never contain diagnosis or prescription details. The patient can reply STOP at any time to opt out.
                                </p>

                                @if ($canManageConsent)
                                    <form method="POST" action="{{ route('clinic.patients.consent.store', $patient) }}">
                                        @csrf
                                        <label for="consent_notes" class="form-label">Note (optional)</label>
                                        <input type="text" id="consent_notes" name="notes" maxlength="255" class="form-control mb-2" placeholder="e.g. Agreed at the front desk">
                                        <div class="d-flex gap-2">
                                            @if ($patient->whatsapp_consent_status !== \App\Enums\ConsentStatus::OptedIn)
                                                <button class="btn btn-success btn-sm" name="status" value="opted_in">Record opt-in</button>
                                            @endif
                                            @if ($patient->whatsapp_consent_status !== \App\Enums\ConsentStatus::OptedOut)
                                                <button class="btn btn-outline-danger btn-sm" name="status" value="opted_out">Record opt-out</button>
                                            @endif
                                        </div>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white fw-semibold">Consent history</div>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead class="table-light"><tr><th>When</th><th>Decision</th><th>Source</th><th>Recorded by</th><th>Note</th></tr></thead>
                                    <tbody>
                                        @forelse ($consents as $consent)
                                            <tr>
                                                <td>{{ $consent->recorded_at->format('d M Y, h:i A') }}</td>
                                                <td><span class="badge text-bg-{{ $consent->status->badgeClass() }}">{{ $consent->status->label() }}</span></td>
                                                <td>{{ \App\Models\PatientNotificationConsent::SOURCES[$consent->source] ?? $consent->source }}</td>
                                                <td>{{ $consent->recorder?->name ?? '-' }}</td>
                                                <td>{{ $consent->notes ?? '-' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-secondary py-3">No consent has been recorded.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

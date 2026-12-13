<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $prescription->prescription_no }} - Prescription</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #1f2933; margin: 0; line-height: 1.45; }
        table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .clinic-name { font-size: 18px; font-weight: bold; margin: 0 0 2px; }
        .muted { color: #5f6b76; }
        .rule { border-top: 2px solid #1f2933; margin: 8px 0 10px; }
        .box { border: 1px solid #c8d0d8; padding: 6px 8px; }
        .box td { vertical-align: top; padding: 1px 0; }
        .label { color: #5f6b76; width: 70px; }
        .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: .5px; margin: 12px 0 4px; border-bottom: 1px solid #c8d0d8; padding-bottom: 2px; }
        .rx { font-size: 20px; font-weight: bold; margin: 12px 0 2px; }
        .meds th { background: #eef1f4; text-align: left; border: 1px solid #c8d0d8; padding: 4px 5px; font-size: 10px; }
        .meds td { border: 1px solid #c8d0d8; padding: 4px 5px; vertical-align: top; }
        .banner { text-align: center; font-weight: bold; padding: 4px; border: 1px dashed #b45309; color: #b45309; margin-bottom: 8px; }
        .signature { margin-top: 36px; }
        .signature td { vertical-align: bottom; }
        .footer { margin-top: 18px; border-top: 1px solid #c8d0d8; padding-top: 5px; font-size: 9px; color: #5f6b76; text-align: center; }
        .toolbar { padding: 10px; background: #f3f4f6; text-align: right; }
        .toolbar button { padding: 6px 14px; font-size: 13px; cursor: pointer; }
        @media print { .toolbar { display: none; } }
        @if ($printMode ?? false)
            body { max-width: 190mm; margin: 0 auto; }
        @endif
    </style>
</head>
<body>
@if ($printMode ?? false)
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print</button>
    </div>
@endif

@php
    $isFinalOrAmended = in_array($prescription->status, ['final', 'amended'], true);
    $genderLabel = $patient?->gender ? ucfirst($patient->gender) : null;
    $ageLabel = $patient?->dob ? $patient->age.' yrs' : null;
    $supersededBy = $prescription->amendments->first();
@endphp

<table class="header">
    <tr>
        @if ($logoSrc)
            <td style="width: 70px;"><img src="{{ $logoSrc }}" alt="" style="max-height: 60px; max-width: 64px;"></td>
        @endif
        <td>
            <p class="clinic-name">{{ $clinic->name }}</p>
            @if ($clinic->address) <div class="muted">{!! nl2br(e($clinic->address)) !!}</div> @endif
            @if ($clinic->phone) <div class="muted">Phone: {{ $clinic->phone }}</div> @endif
        </td>
        <td style="width: 38%; text-align: right;">
            <strong>{{ $prescription->doctor_signature_name ?? $prescription->doctor?->name }}</strong>
            @if ($doctorProfile?->qualification) <div>{{ $doctorProfile->qualification }}</div> @endif
            @if ($doctorProfile?->specialization) <div class="muted">{{ $doctorProfile->specialization }}</div> @endif
            @if ($doctorProfile?->registration_no) <div class="muted">Reg. No: {{ $doctorProfile->registration_no }}</div> @endif
        </td>
    </tr>
</table>

<div class="rule"></div>

@if ($prescription->isDraft())
    <div class="banner">DRAFT - not valid until finalized by the doctor</div>
@elseif ($prescription->isAmended())
    <div class="banner">AMENDED - superseded{{ $supersededBy ? ' by '.$supersededBy->prescription_no : '' }}</div>
@elseif ($prescription->status === 'void')
    <div class="banner">VOID</div>
@endif

<table class="box">
    <tr>
        <td style="width: 55%;">
            <table>
                <tr><td class="label">Patient</td><td><strong>{{ $patient?->name }}</strong></td></tr>
                <tr><td class="label">UHID</td><td>{{ $patient?->uhid }}</td></tr>
                <tr><td class="label">Age / Sex</td><td>{{ collect([$ageLabel, $genderLabel])->filter()->implode(' / ') ?: '-' }}</td></tr>
                <tr><td class="label">Mobile</td><td>{{ $patient?->mobile ?? '-' }}</td></tr>
            </table>
        </td>
        <td>
            <table>
                <tr><td class="label">Rx No</td><td><strong>{{ $prescription->prescription_no }}</strong></td></tr>
                <tr><td class="label">Date</td><td>{{ ($prescription->finalized_at ?? $prescription->prescribed_at ?? $prescription->created_at)->format('d M Y') }}</td></tr>
                @if ($prescription->amendedFrom)
                    <tr><td class="label">Amends</td><td>{{ $prescription->amendedFrom->prescription_no }}</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

@if (filled($prescription->symptoms))
    <div class="section-title">Symptoms</div>
    <div>{!! nl2br(e($prescription->symptoms)) !!}</div>
@endif

@if (filled($prescription->diagnosis))
    <div class="section-title">Diagnosis</div>
    <div>{!! nl2br(e($prescription->diagnosis)) !!}</div>
@endif

@if (filled($prescription->clinical_notes))
    <div class="section-title">Clinical notes</div>
    <div>{!! nl2br(e($prescription->clinical_notes)) !!}</div>
@endif

<div class="rx">&#8478;</div>
<table class="meds">
    <thead>
        <tr>
            <th style="width: 4%;">#</th>
            <th style="width: 26%;">Medicine</th>
            <th>Dosage</th>
            <th>Frequency</th>
            <th>Duration</th>
            <th>Food timing</th>
            <th style="width: 22%;">Instructions</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($prescription->items as $item)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td><strong>{{ $item->medicine_name }}</strong></td>
                <td>{{ $item->dosage ?? '-' }}</td>
                <td>{{ $item->frequency ?? '-' }}</td>
                <td>{{ $item->duration ?? '-' }}</td>
                <td>{{ $foodTimingLabels[$item->food_timing] ?? '-' }}</td>
                <td>{{ $item->instructions ?? '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" style="text-align: center;">No medicines entered.</td></tr>
        @endforelse
    </tbody>
</table>

@if (filled($prescription->lab_recommendations))
    <div class="section-title">Lab recommendations</div>
    <div>{!! nl2br(e($prescription->lab_recommendations)) !!}</div>
@endif

@if ($prescription->follow_up_date || filled($prescription->follow_up_instructions))
    <div class="section-title">Follow-up</div>
    @if ($prescription->follow_up_date)
        <div><strong>Date:</strong> {{ $prescription->follow_up_date->format('d M Y') }}</div>
    @endif
    @if (filled($prescription->follow_up_instructions))
        <div>{!! nl2br(e($prescription->follow_up_instructions)) !!}</div>
    @endif
@endif

@if ($prescription->amendment_reason)
    <div class="section-title">Amendment reason</div>
    <div>{!! nl2br(e($prescription->amendment_reason)) !!}</div>
@endif

<table class="signature">
    <tr>
        <td>&nbsp;</td>
        <td style="width: 45%; text-align: center;">
            @if ($isFinalOrAmended && $prescription->doctor_signature_name)
                <div style="font-size: 13px; font-style: italic; margin-bottom: 2px;">{{ $prescription->doctor_signature_name }}</div>
            @else
                <div style="height: 18px;"></div>
            @endif
            <div style="border-top: 1px solid #1f2933; padding-top: 3px;">
                Doctor's signature<br>
                <span class="muted">Date: {{ $prescription->finalized_at?->format('d M Y') ?? '____________' }}</span>
            </div>
        </td>
    </tr>
</table>

<div class="footer">
    Prescription content is entered and approved by the treating doctor. This system does not generate medical advice.
</div>
</body>
</html>

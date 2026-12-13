<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, sans-serif; color: #212529; font-size: 14px;">
    <p>Hello{{ $prescription->patient ? ' '.$prescription->patient->name : '' }},</p>

    <p>
        Please find attached your prescription <strong>{{ $prescription->prescription_no }}</strong>
        issued on {{ $prescription->finalized_at?->format('d M Y') ?? $prescription->prescribed_at?->format('d M Y') }}
        by {{ $prescription->doctor_signature_name ?? $prescription->doctor?->name }}
        at {{ $clinic->name }}.
    </p>

    <p>If you have any questions, please contact the clinic{{ $clinic->phone ? ' on '.$clinic->phone : '' }}.</p>

    <p style="color: #6c757d; font-size: 12px;">
        Prescription content is entered and approved by the treating doctor.
        This system does not generate medical advice.
    </p>
</body>
</html>

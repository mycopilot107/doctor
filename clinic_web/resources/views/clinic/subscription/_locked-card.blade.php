{{-- Placeholder shown where a plan feature is not available. --}}
<div class="card border-0 shadow-sm {{ $class ?? '' }}">
    <div class="card-header bg-white fw-semibold">{{ $title }} <span class="badge text-bg-secondary ms-1">Locked</span></div>
    <div class="card-body text-center text-secondary py-4">
        <div class="mb-2">{{ $message ?? 'Not included in your current plan.' }}</div>
        @if ($canUpgrade ?? false)
            <a href="{{ route('clinic.subscription.show', ['feature' => $feature ?? 'advanced_reports']) }}" class="btn btn-sm btn-outline-primary">Upgrade plan</a>
        @else
            <small>Ask the clinic owner to upgrade.</small>
        @endif
    </div>
</div>

{{-- Subscription status notice shown above the page content of the clinic area. --}}
@php
    $remaining = $subscription?->daysRemaining();
    $inGrace = $subscription?->isInGracePeriod() ?? false;
    $endingSoon = $subscription !== null
        && $subscription->grantsAccess()
        && ! $inGrace
        && in_array($subscription->status, [\App\Enums\SubscriptionStatus::Active, \App\Enums\SubscriptionStatus::Trial], true)
        && $remaining !== null
        && $remaining <= 7;
    $cancelledEnding = $subscription?->status === \App\Enums\SubscriptionStatus::Cancelled && $subscription->grantsAccess();
@endphp

@if ($inGrace)
    <div class="alert alert-danger d-print-none" role="alert">
        <strong>Your subscription has ended.</strong>
        You can keep working until {{ $subscription->graceEndsAt()->format('d M Y') }}, after which access is blocked.
        @if ($isOwner)
            <a href="{{ route('clinic.subscription.show') }}" class="alert-link">Renew now</a>
        @else
            Please ask the clinic owner to renew the plan.
        @endif
    </div>
@elseif ($endingSoon || $cancelledEnding)
    <div class="alert alert-warning d-print-none" role="alert">
        @if ($subscription->status === \App\Enums\SubscriptionStatus::Trial)
            Your trial ends {{ $remaining <= 0 ? 'today' : 'in '.$remaining.' '.\Illuminate\Support\Str::plural('day', $remaining) }}.
        @elseif ($cancelledEnding)
            Your plan is cancelled and ends on {{ $subscription->ends_at->format('d M Y') }}.
        @else
            Your {{ $subscription->plan?->name }} plan ends {{ $remaining <= 0 ? 'today' : 'in '.$remaining.' '.\Illuminate\Support\Str::plural('day', $remaining) }}.
        @endif
        @if ($isOwner)
            <a href="{{ route('clinic.subscription.show') }}" class="alert-link">Renew or change plan</a>
        @endif
    </div>
@endif

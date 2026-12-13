{{-- "x of y used" hint next to an Add button; $usage comes from PlanAccessService::summary(). --}}
<span class="small {{ $usage['at_limit'] ? 'text-danger' : 'text-secondary' }}">
    {{ $usage['usage'] }} of {{ $usage['limit'] ?? 'unlimited' }} {{ $noun }} used
    @if ($usage['at_limit'])
        &middot; <a href="{{ route('clinic.subscription.show') }}">Upgrade to add more</a>
    @endif
</span>

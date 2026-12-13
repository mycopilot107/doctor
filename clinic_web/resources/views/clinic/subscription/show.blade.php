@extends('layouts.clinic')

@section('title', 'Subscription')

@section('content')
    <h2 class="h4 mb-3">Subscription &amp; billing</h2>

    @if ($upgradeFeature)
        <div class="alert alert-info">
            <strong>{{ $upgradeFeature->label() }}</strong> is not included in your current plan.
            @if ($suggestedPlan)
                It is available on the <strong>{{ $suggestedPlan->name }}</strong> plan and above.
            @endif
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">Current plan</div>
        <div class="card-body">
            @if ($subscription)
                @php($inGrace = $subscription->isInGracePeriod())
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="fs-5 fw-semibold">{{ $subscription->plan?->name }}</div>
                    <span class="badge text-bg-{{ $subscription->status->badgeClass() }}">{{ $subscription->status->label() }}</span>
                    @if ($subscription->billing_cycle)
                        <span class="badge text-bg-light border">{{ ucfirst($subscription->billing_cycle) }}</span>
                    @endif
                    @if ($subscription->grantsAccess())
                        <span class="badge text-bg-success">Access enabled</span>
                    @else
                        <span class="badge text-bg-danger">Access blocked</span>
                    @endif
                </div>
                <div class="text-secondary small mt-2">
                    @if ($subscription->starts_at) Started {{ $subscription->starts_at->format('d M Y') }}. @endif
                    @if ($subscription->ends_at)
                        {{ $subscription->ends_at->isFuture() ? 'Renews / ends' : 'Ended' }} {{ $subscription->ends_at->format('d M Y') }}
                        @if ($subscription->ends_at->isFuture())
                            ({{ $subscription->daysRemaining() }} {{ \Illuminate\Support\Str::plural('day', $subscription->daysRemaining()) }} left).
                        @else
                            .
                        @endif
                    @endif
                </div>
                @if ($inGrace)
                    <div class="alert alert-warning mt-3 mb-0">
                        Your paid period has ended. Access continues until
                        <strong>{{ $subscription->graceEndsAt()->format('d M Y') }}</strong>. Renew below to avoid interruption.
                    </div>
                @elseif (! $subscription->grantsAccess())
                    <div class="alert alert-danger mt-3 mb-0">
                        Your subscription has expired and the clinic area is blocked. Your data is safe: choose a plan below to continue.
                    </div>
                @endif
            @else
                <div class="text-secondary">This clinic has no subscription yet. Choose a plan below.</div>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">Plan usage</div>
        <div class="card-body">
            <div class="row g-3">
                @foreach ($usage['limits'] as $item)
                    @php($percent = $item['limit'] ? min(100, (int) round($item['usage'] / max(1, $item['limit']) * 100)) : 0)
                    <div class="col-sm-6 col-lg-4">
                        <div class="d-flex justify-content-between small">
                            <span>{{ $item['label'] }}</span>
                            <span class="fw-semibold">{{ $item['usage'] }} / {{ $item['limit'] ?? 'Unlimited' }}</span>
                        </div>
                        @if ($item['limit'] !== null)
                            <div class="progress" style="height: 6px;">
                                <div class="progress-bar {{ $item['at_limit'] ? 'bg-danger' : ($percent >= 80 ? 'bg-warning' : '') }}" style="width: {{ $percent }}%"></div>
                            </div>
                            @if ($item['at_limit'])
                                <div class="small text-danger mt-1">Limit reached. Upgrade to add more.</div>
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
            <hr>
            <div class="d-flex flex-wrap gap-2">
                @foreach ($usage['features'] as $feature)
                    <span class="badge {{ $feature['enabled'] ? 'text-bg-success' : 'text-bg-light border text-secondary' }}" title="{{ $feature['description'] }}">
                        {{ $feature['enabled'] ? '✓' : '🔒' }} {{ $feature['label'] }}
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    <div id="checkout-alert" class="alert alert-danger d-none" role="alert"></div>

    @if (! $razorpayConfigured && ! $manualActivation)
        <div class="alert alert-warning">
            Online payments are not configured yet. Please contact support to have a plan activated for your clinic.
        </div>
    @elseif (! $razorpayConfigured && $manualActivation)
        <div class="alert alert-info">
            Demo mode: Razorpay is not configured, so choosing a plan activates it immediately without payment.
        </div>
    @endif

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="h5 mb-0">Choose a plan</h3>
        <div class="btn-group" role="group" aria-label="Billing cycle">
            <input type="radio" class="btn-check" name="billing_cycle" id="cycle-monthly" value="monthly" autocomplete="off" checked>
            <label class="btn btn-outline-primary btn-sm" for="cycle-monthly">Monthly</label>
            <input type="radio" class="btn-check" name="billing_cycle" id="cycle-yearly" value="yearly" autocomplete="off">
            <label class="btn btn-outline-primary btn-sm" for="cycle-yearly">Yearly</label>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @forelse ($plans as $plan)
            @php($isCurrent = $subscription?->plan_id === $plan->id && $subscription?->grantsAccess())
            @php($isSuggested = $suggestedPlan?->id === $plan->id)
            <div class="col-md-6 col-xl-4">
                <div class="card shadow-sm h-100 {{ $isCurrent || $isSuggested ? 'border border-primary' : 'border-0' }}">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start">
                            <h2 class="h5">{{ $plan->name }}</h2>
                            @if ($isCurrent) <span class="badge text-bg-primary">Current</span> @elseif ($isSuggested) <span class="badge text-bg-info">Recommended</span> @endif
                        </div>

                        @foreach (\App\Enums\BillingCycle::cases() as $cycle)
                            @php($quote = $quotes[$plan->id][$cycle->value] ?? null)
                            <div class="js-cycle-panel mb-3" data-cycle="{{ $cycle->value }}" @if ($cycle->value !== 'monthly') hidden @endif>
                                @if ($quote)
                                    <div class="fs-3 fw-semibold">
                                        ₹{{ number_format($quote['plan_price'], 0) }}<span class="fs-6 text-secondary"> / {{ $cycle === \App\Enums\BillingCycle::Yearly ? 'year' : 'month' }}</span>
                                    </div>
                                    @if ($cycle === \App\Enums\BillingCycle::Yearly && $plan->price_monthly > 0 && $quote['plan_price'] < $plan->price_monthly * 12)
                                        <div class="small text-success">Save {{ round((1 - $quote['plan_price'] / ($plan->price_monthly * 12)) * 100) }}% vs monthly</div>
                                    @endif
                                    @if ($quote['credit'] > 0 || $quote['tax'] > 0)
                                        <div class="small text-secondary mt-1">
                                            @if ($quote['credit'] > 0) Credit for unused time: -₹{{ number_format($quote['credit'], 2) }}.<br> @endif
                                            @if ($quote['tax'] > 0) GST {{ rtrim(rtrim(number_format($quote['tax_percent'], 2), '0'), '.') }}%: ₹{{ number_format($quote['tax'], 2) }}.<br> @endif
                                            <strong>Pay today: ₹{{ number_format($quote['total'], 2) }}</strong>
                                        </div>
                                    @endif
                                @else
                                    <div class="text-secondary">Not available for {{ strtolower($cycle->label()) }} billing.</div>
                                @endif
                            </div>
                        @endforeach

                        <ul class="small mb-3">
                            @foreach ($plan->features ?? [] as $feature)
                                <li>{{ $feature }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn btn-primary mt-auto js-choose-plan"
                                data-plan="{{ $plan->id }}"
                                data-available='@json(array_map(fn ($q) => $q !== null, $quotes[$plan->id] ?? []))'
                                @disabled(! $razorpayConfigured && ! $manualActivation)>
                            {{ $isCurrent ? 'Renew / extend' : 'Choose '.$plan->name }}
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12 text-secondary">No plans are available right now.</div>
        @endforelse
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Payments &amp; invoices</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Date</th><th>Plan</th><th class="text-end">Amount</th><th>Status</th><th>Reference</th><th class="text-end">Invoice</th></tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td>{{ ($payment->paid_at ?? $payment->created_at)->format('d M Y H:i') }}</td>
                            <td>{{ $payment->subscription?->plan?->name }}
                                @if ($payment->subscription?->billing_cycle) <span class="text-secondary small">({{ $payment->subscription->billing_cycle }})</span> @endif
                            </td>
                            <td class="text-end">{{ $payment->currency }} {{ number_format($payment->amount, 2) }}</td>
                            <td>
                                <span class="badge text-bg-{{ $payment->statusBadgeClass() }}">{{ ucfirst($payment->status) }}</span>
                                @if ($payment->status === 'failed' && $payment->failure_reason)
                                    <div class="small text-danger">{{ $payment->failure_reason }}</div>
                                @endif
                            </td>
                            <td class="small text-secondary">{{ $payment->razorpay_payment_id ?? ($payment->meta['source'] ?? '-') }}</td>
                            <td class="text-end">
                                @if ($payment->invoice)
                                    <a href="{{ route('clinic.subscription.invoices.download', $payment->invoice->id) }}" class="btn btn-sm btn-outline-secondary">{{ $payment->invoice->invoice_no }}</a>
                                @else
                                    <span class="text-secondary">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">No payments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    @if ($razorpayConfigured)
        <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    @endif
    <script>
        (function () {
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const alertBox = document.getElementById('checkout-alert');
            const orderUrl = @json(route('clinic.subscription.order'));
            const verifyUrl = @json(route('clinic.subscription.verify'));

            function showError(message) {
                alertBox.textContent = message;
                alertBox.classList.remove('d-none');
            }

            async function post(url, payload) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify(payload),
                });
                const body = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(body.message || 'Something went wrong.');
                }
                return body;
            }

            function selectedCycle() {
                return document.querySelector('input[name="billing_cycle"]:checked').value;
            }

            function syncCycle() {
                const cycle = selectedCycle();
                document.querySelectorAll('.js-cycle-panel').forEach(function (panel) {
                    panel.hidden = panel.dataset.cycle !== cycle;
                });
                document.querySelectorAll('.js-choose-plan').forEach(function (button) {
                    const available = JSON.parse(button.dataset.available || '{}');
                    button.disabled = available[cycle] === false || button.dataset.locked === '1';
                });
            }

            document.querySelectorAll('input[name="billing_cycle"]').forEach(function (input) {
                input.addEventListener('change', syncCycle);
            });

            document.querySelectorAll('.js-choose-plan').forEach(function (button) {
                button.dataset.locked = button.disabled ? '1' : '0';
                button.addEventListener('click', async function () {
                    alertBox.classList.add('d-none');
                    button.disabled = true;

                    try {
                        const order = await post(orderUrl, { plan_id: button.dataset.plan, billing_cycle: selectedCycle() });

                        if (order.mode === 'manual') {
                            window.location.href = order.redirect;
                            return;
                        }

                        const checkout = new Razorpay({
                            key: order.key,
                            amount: order.amount,
                            currency: order.currency,
                            name: order.name,
                            description: order.description,
                            order_id: order.order_id,
                            prefill: order.prefill,
                            handler: async function (response) {
                                try {
                                    const result = await post(verifyUrl, response);
                                    window.location.href = result.redirect;
                                } catch (error) {
                                    showError(error.message);
                                    button.disabled = false;
                                }
                            },
                            modal: { ondismiss: function () { button.disabled = false; } },
                        });
                        // A failed attempt is recorded by the server (webhook); the
                        // customer can retry inside the same checkout window.
                        checkout.on('payment.failed', function (response) {
                            showError((response.error && response.error.description) || 'The payment failed. You have not been charged.');
                        });
                        checkout.open();
                    } catch (error) {
                        showError(error.message);
                        button.disabled = false;
                    }
                });
            });

            syncCycle();
        })();
    </script>
@endpush

{{-- Abbonamento: codice sconto o pagamento, in una pagina sola (App\Services\Activation) --}}
<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')
    <style>
        .kab-wrap { max-width: 640px; margin: 0 auto; }
        .kab-price { font-size: 2.3rem; font-weight: 800; letter-spacing: -.02em; color: #fff; line-height: 1.1; }
        .kab-old { font-size: 1.1rem; color: rgba(248,250,252,.5); text-decoration: line-through; margin-right: .4rem; }
        .kab-row { display: flex; gap: .5rem; flex-wrap: wrap; }
        .kab-row .kx-input { flex: 1 1 200px; font-size: 16px; }
        .kab-info { white-space: pre-line; overflow-wrap: anywhere; line-height: 1.6; background: rgba(2,11,18,.55); border: 1px solid rgba(255,255,255,.14); border-radius: 12px; padding: .9rem 1rem; margin: .8rem 0 1rem; }
        .kab-list { margin: .9rem 0 0; padding: 0; list-style: none; display: grid; gap: .35rem; color: rgba(248,250,252,.8); font-size: .92rem; }
        .kab-list li::before { content: "✓"; color: #8bc53f; font-weight: 700; margin-right: .5rem; }
    </style>
    @php
        $waiting = $pending && $pending->payment_method;
        // Con una richiesta aperta l'importo è quello già calcolato, sconto compreso
        $applied = $pending && $selected && $pending->plan_id === $selected['plan']->id && $pending->billing === $selected['billing'] ? $pending : null;
        $due = (float) ($applied?->amount_due ?? $selected['price'] ?? 0);
        $money = fn ($amount) => \App\Services\DiscountCodes::money((float) $amount);
    @endphp

    <div class="km-shell kx-page"><div class="kab-wrap">
        <div class="kx-head">
            <p class="kx-eyebrow">{{ __('subscription.eyebrow') }}</p>
            <h1>{{ __($active ? 'subscription.active_title' : ($waiting ? 'subscription.waiting_title' : ($needed ? 'subscription.activate_title' : 'subscription.page_title'))) }}</h1>
            @if (! $active && ! $waiting)
                <p>{{ __($needed ? 'subscription.activate_text' : 'subscription.optional_text') }}</p>
            @endif
        </div>

        @if (session('error') || $errors->any())
            <div class="kx-alert kx-alert-warn" role="alert">{{ session('error') ?? $errors->first() }}</div>
        @endif

        @if ($active)
            <section class="kx-card">
                <h2>{{ $active->plan?->name }}</h2>
                <p style="margin:0;">@if ($active->payment_method === \App\Enums\PaymentMethod::Free)<span class="kx-pill kx-pill-green" style="margin-right:.5rem;">{{ __('subscription.free') }}</span>@endif{{ $active->ends_at ? __('subscription.active_until', ['date' => $active->ends_at->format('d/m/Y')]) : __('subscription.active_forever') }}</p>
                @includeWhen($active->plan, 'subscriptions._features', ['plan' => $active->plan])
                <div class="kx-actions" style="margin-top:1rem;"><a href="{{ route('dashboard') }}" class="kx-btn kx-btn-primary">{{ __('subscription.go_dashboard') }}</a></div>
            </section>
        @elseif ($waiting)
            <section class="kx-card">
                <p style="margin:0;line-height:1.6;">{{ __('subscription.waiting_text', ['price' => $money($pending->amount_due ?? $pending->plan?->priceFor($pending->billing ?? 'yearly'))]) }}</p>
                @if ($profileMissing)
                    <p class="kx-muted" style="margin:1rem 0 .7rem;">{{ __('subscription.waiting_profile') }}</p>
                    <a href="{{ route('profile.essentials') }}" class="kx-btn kx-btn-primary">{{ __('subscription.complete_profile') }}</a>
                @endif
                <form method="POST" action="{{ route('subscriptions.cancel', $pending) }}" style="margin-top:1.1rem;">
                    @csrf @method('DELETE')
                    <button type="submit" class="kx-muted" style="background:none;border:0;padding:0;cursor:pointer;text-decoration:underline;font:inherit;font-size:.85rem;">{{ __('subscription.undo') }}</button>
                </form>
            </section>
        @else
            @if ($options->count() > 1)
                <nav class="kx-tabs" aria-label="{{ __('subscription.choose') }}">
                    @foreach ($options as $key => $option)
                        <a href="{{ route('subscriptions.index', array_filter(['piano' => $key, 'codice' => $code])) }}" class="kx-tab {{ $option == $selected ? 'is-active' : '' }}">
                            {{ $option['plan']->name }}{{ $option['price'] > 0 ? ' · ' . $money($option['price']) . __($option['billing'] === 'monthly' ? 'subscription.per_month' : 'subscription.per_year') : '' }}
                        </a>
                    @endforeach
                </nav>
            @endif

            <section class="kx-card">
                <h2>{{ $selected['plan']->name }}</h2>
                <div>
                    @if ($applied?->discount_percent)<span class="kab-old">{{ $money($selected['price']) }}</span>@endif
                    <span class="kab-price">{{ $due > 0 ? $money($due) : __('subscription.free') }}</span>
                    @if ($due > 0)<span class="kx-muted">{{ __($selected['billing'] === 'monthly' ? 'subscription.per_month' : 'subscription.per_year') }}</span>@endif
                    @if ($applied?->discount_percent)<span class="kx-pill kx-pill-green" style="vertical-align:middle;margin-left:.4rem;">-{{ $applied->discount_percent }}%</span>@endif
                </div>
                @if ($selected['plan']->description)<p class="kx-muted" style="margin:.6rem 0 0;">{{ $selected['plan']->description }}</p>@endif
                @include('subscriptions._features', ['plan' => $selected['plan']])
            </section>

            @if ($selected['billing'] === 'yearly' && $selected['price'] > 0)
                <section class="kx-card">
                    <h2><label for="kab-code">{{ __($applied?->discount_percent ? 'subscription.other_code' : 'subscription.have_code') }}</label></h2>
                    <form method="POST" action="{{ route('subscriptions.code') }}" class="kab-row">
                        @csrf
                        <input type="hidden" name="plan_id" value="{{ $selected['plan']->id }}">
                        <input id="kab-code" class="kx-input" style="text-transform:uppercase;" type="text" name="discount_code" value="{{ $code }}" maxlength="60" required autocomplete="off" placeholder="{{ __('subscription.code_placeholder') }}">
                        <button type="submit" class="kx-btn {{ $applied?->discount_percent ? '' : 'kx-btn-primary' }}">{{ __('subscription.code_apply') }}</button>
                    </form>
                </section>
            @endif

            <section class="kx-card">
                <h2>{{ $due > 0 ? __('subscription.pay_title', ['price' => $money($due)]) : __('subscription.request_title') }}</h2>
                @if ($due > 0)
                    @if (filled($paymentInfo))
                        <div class="kab-info">{{ $paymentInfo }}</div>
                    @else
                        <p class="kx-muted" style="margin:0 0 1rem;">{{ __('subscription.pay_no_info') }}</p>
                    @endif
                @endif
                <form method="POST" action="{{ route('subscriptions.request') }}">
                    @csrf
                    <input type="hidden" name="plan_id" value="{{ $selected['plan']->id }}">
                    <input type="hidden" name="billing" value="{{ $selected['billing'] }}">
                    <div class="kx-field">
                        <label class="kx-label" for="kab-method">{{ __('subscription.payment_method') }}</label>
                        <select id="kab-method" name="payment_method" class="kx-select" required>
                            @foreach ($methods as $method)
                                <option value="{{ $method->value }}" @selected(old('payment_method') === $method->value)>{{ __('subscription.method_' . $method->value) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="kx-field">
                        <label class="kx-label" for="kab-ref">{{ __('subscription.payment_reference') }}</label>
                        <input id="kab-ref" class="kx-input" type="text" name="payment_reference" value="{{ old('payment_reference') }}" maxlength="255">
                    </div>
                    <button type="submit" class="kx-btn {{ $applied?->discount_percent ? 'kx-btn-primary' : '' }}">{{ __('subscription.paid_button') }}</button>
                </form>
            </section>
        @endif
    </div></div>
</x-app-layout>

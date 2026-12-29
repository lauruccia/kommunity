<style>
    .kdc-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 215px), 1fr)); margin-top: 1rem; }
    .kdc-card { display: flex; flex-direction: column; gap: .7rem; background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.1); border-radius: 18px; padding: 1.1rem; }
    .kdc-code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 1rem; font-weight: 700; color: #fff; background: rgba(2,11,18,.55); border: 1px dashed rgba(139,197,63,.55);
        border-radius: 12px; padding: .7rem .4rem; text-align: center; overflow-wrap: anywhere; user-select: all; }
</style>
<section class="kx-card">
    <h2>{{ __('discount_codes.title', ['month' => now()->translatedFormat('F Y')]) }}</h2>
    <p class="kx-muted" style="margin:0;">{{ __('discount_codes.intro', ['date' => $codes->first()->expiresAt()->format('d/m/Y')]) }}</p>
    <p class="kx-muted kx-small" style="margin:.5rem 0 0;">{{ __('discount_codes.approval') }}</p>
    @unless ($plansReady)
        <div class="kx-alert kx-alert-warn" style="margin:1rem 0 0;">{{ __('discount_codes.no_plan') }}</div>
    @endunless

    <div class="kdc-grid">
        @foreach ($codes as $code)
            @php
                $kdcText = __($code->percent === 100 ? 'discount_codes.message_free' : 'discount_codes.message', [
                    'percent' => $code->percent, 'code' => $code->code, 'date' => $code->expiresAt()->format('d/m/Y'),
                    'url' => route('subscriptions.index', ['codice' => $code->code]),
                ]);
            @endphp
            <div class="kdc-card">
                <div style="display:grid;gap:.5rem;justify-items:start;">
                    <strong style="font-size:1.15rem;">{{ $code->percent === 100 ? __('discount_codes.free') : __('discount_codes.off', ['percent' => $code->percent]) }}</strong>
                    <span class="kx-pill {{ $code->uses_count ? 'kx-pill-green' : '' }}">{{ trans_choice('discount_codes.uses', $code->uses_count) }}</span>
                </div>
                @if ($yearlyPrice)
                    <div class="kx-muted kx-small">
                        {{ $code->percent === 100
                            ? __('discount_codes.pays_nothing')
                            : __('discount_codes.pays', ['price' => \App\Services\DiscountCodes::money(\App\Services\DiscountCodes::discounted($yearlyPrice, $code->percent)), 'full' => \App\Services\DiscountCodes::money($yearlyPrice)]) }}
                    </div>
                @endif
                <div class="kdc-code">{{ $code->code }}</div>
                <button type="button" class="kx-btn kx-btn-primary" data-kdc-copy="{{ $code->code }}" data-done="{{ __('discount_codes.copied') }}">{{ __('discount_codes.copy') }}</button>
                @if ($plansReady)
                    <a class="kx-btn" href="https://wa.me/?text={{ rawurlencode($kdcText) }}" target="_blank" rel="noopener">{{ __('discount_codes.whatsapp') }}</a>
                @endif
                <form method="POST" action="{{ route('planet-admin.discounts.replace', [$chapter, $code]) }}" style="text-align:center;"
                      onsubmit="return confirm(@js(__('discount_codes.replace_confirm', ['code' => $code->code])))">
                    @csrf
                    <button type="submit" class="kx-muted kx-small" style="background:none;border:0;cursor:pointer;text-decoration:underline;font:inherit;font-size:.82rem;">{{ __('discount_codes.replace') }}</button>
                </form>
            </div>
        @endforeach
    </div>
</section>
@include('partials.copy-discount-code')

{{-- Codici sconto del mese (App\Services\DiscountCodes) --}}
<x-filament-panels::page>
    <style>
        .dc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,13rem),1fr));gap:.8rem}
        .dc-item{border:1px solid rgba(128,128,128,.25);border-radius:.75rem;padding:.8rem;display:grid;gap:.45rem;align-content:start}
        .dc-code{font-family:ui-monospace,Menlo,Consolas,monospace;font-weight:700;overflow-wrap:anywhere;user-select:all}
        .dc-soft{opacity:.7;font-size:.82rem}
        .dc-copy{background:#8bc53f;color:#020b12;font-weight:700;font-size:.85rem;border-radius:99px;padding:.45rem .9rem;cursor:pointer}
        .dc-link{font-size:.8rem;text-decoration:underline;opacity:.75;cursor:pointer}
    </style>

    @unless ($plansReady)
        <x-filament::section>
            Non c'è ancora un piano attivo con il prezzo annuale, quindi i codici non si possono usare. Il prezzo si imposta in
            <a href="{{ \App\Filament\Resources\SubscriptionPlans\SubscriptionPlanResource::getUrl() }}" style="text-decoration:underline;">Piani abbonamento</a>.
            Attenzione: da quando un piano è attivo, K-Members si apre solo a chi ha un abbonamento.
        </x-filament::section>
    @endunless

    @foreach ($chapters as $chapter)
        <x-filament::section wire:key="dc-{{ $chapter?->id ?? 0 }}" :heading="$chapter?->name ?? 'Kommunity (codici generali)'"
            :description="$chapter ? null : 'Da dare a chi non fa capo a un Pianeta. Li vedono solo gli admin.'">
            <div class="dc-grid">
                @foreach ($codes[$chapter?->id ?? 0] as $code)
                    <div class="dc-item" wire:key="dc-code-{{ $code->id }}">
                        <strong>{{ $code->percent === 100 ? 'Gratis (100%)' : 'Sconto ' . $code->percent . '%' }}</strong>
                        @if ($yearlyPrice)<span class="dc-soft">Da pagare: {{ \App\Services\DiscountCodes::money(\App\Services\DiscountCodes::discounted($yearlyPrice, $code->percent)) }}</span>@endif
                        <span class="dc-code">{{ $code->code }}</span>
                        <span class="dc-soft">{{ trans_choice('discount_codes.uses', $code->uses_count, [], 'it') }}</span>
                        <button type="button" class="dc-copy" data-kdc-copy="{{ $code->code }}" data-done="Copiato">Copia codice</button>
                        @if ($plansReady)<a class="dc-link" style="text-align:center;" href="https://wa.me/?text={{ rawurlencode($message($code)) }}" target="_blank" rel="noopener">Manda su WhatsApp</a>@endif
                        <button type="button" class="dc-link" wire:click="replaceCode({{ $code->id }})"
                            wire:confirm="Il codice {{ $code->code }} smetterà subito di funzionare e ne avrai uno nuovo. Continuare?">Cambia codice</button>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endforeach
    @include('partials.copy-discount-code')
</x-filament-panels::page>

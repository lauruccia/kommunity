{{-- "Di cosa hai bisogno?": una frase, due strade, risposta immediata --}}
@php
    $mode = old('mode', $mode ?? 'solve');
    $zone = old('zone', $zone ?? 'all');
    $zones = app(\App\Services\KMatch\NeedFinder::class)->zones(auth()->user()->memberProfile);
@endphp
<style>
    .kn-mode { display:inline-flex; align-items:center; gap:.5rem; min-height:2.6rem; padding:.35rem .95rem; border-radius:999px; border:1px solid rgba(255,255,255,.18); cursor:pointer; font-size:.9rem; color:var(--km-text); }
    .kn-mode input { accent-color:#8bc53f; margin:0; }
    .kn-mode:has(input:checked) { border-color:rgba(139,197,63,.7); background:rgba(139,197,63,.14); }
    .kn-mode:focus-within { outline:2px solid #8bc53f; outline-offset:2px; }
</style>
<section class="km-dark-card km-box" style="margin-bottom:1.2rem;">
    <h2><label for="km-need">{{ __('kmatch_network.need_title') }}</label></h2>
    <form method="POST" action="{{ route('kmatch.need.search') }}" style="display:grid;gap:.7rem;">
        @csrf
        <div role="radiogroup" aria-label="{{ __('kmatch_network.mode_label') }}" style="display:flex;flex-wrap:wrap;gap:.5rem;">
            @foreach (['solve', 'introduce'] as $m)
                <label class="kn-mode"><input type="radio" name="mode" value="{{ $m }}" @checked($mode === $m)
                    data-ph="{{ __('kmatch_network.need_ph' . ($m === 'introduce' ? '_introduce' : '')) }}" onchange="document.getElementById('km-need').placeholder = this.dataset.ph">{{ __('kmatch_network.mode_' . $m) }}</label>
            @endforeach
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:.6rem;">
            <input id="km-need" type="text" name="need" required minlength="4" maxlength="200" class="km-dark-input" style="flex:1 1 260px;font-size:16px;"
                   value="{{ old('need', $need) }}" placeholder="{{ __('kmatch_network.need_ph' . ($mode === 'introduce' ? '_introduce' : '')) }}">
            @if (count($zones) > 1)
                <select name="zone" class="km-dark-input" style="flex:0 1 180px;" aria-label="{{ __('kmatch_network.zone_label') }}">
                    @foreach ($zones as $z)<option value="{{ $z }}" @selected($zone === $z)>{{ __('kmatch_network.zone_' . $z) }}</option>@endforeach
                </select>
            @endif
            <button type="submit" class="km-cta-primary">{{ __('kmatch_network.need_submit') }}</button>
        </div>
    </form>
    @error('need') <p class="km-help" style="color:#fca5a5;margin-top:.5rem;">{{ $message }}</p> @enderror
</section>

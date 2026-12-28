{{-- "Di cosa hai bisogno?": una frase, risposta immediata --}}
@php
    $zone = old('zone', $zone ?? 'all');
    $zones = app(\App\Services\KMatch\NeedFinder::class)->zones(auth()->user()->memberProfile);
@endphp
<section class="km-dark-card km-box" style="margin-bottom:1.2rem;">
    <h2><label for="km-need">{{ __('kmatch_network.need_title') }}</label></h2>
    <p id="km-need-help" style="margin:0 0 .8rem;">{{ __('kmatch_network.need_text') }}</p>
    <form method="POST" action="{{ route('kmatch.need.search') }}" style="display:grid;gap:.7rem;">
        @csrf
        <div style="display:flex;flex-wrap:wrap;gap:.6rem;">
            <input id="km-need" type="text" aria-describedby="km-need-help" name="need" required minlength="4" maxlength="200" class="km-dark-input" style="flex:1 1 260px;font-size:16px;"
                   value="{{ old('need', $need) }}" placeholder="{{ __('kmatch_network.need_ph') }}">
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

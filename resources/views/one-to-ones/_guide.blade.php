{{-- Traccia dell'incontro: chi è, perché vi siete trovati, tre domande da fare --}}
<section class="ko-card" id="traccia">
    <h2>{{ __('oto.guide_title') }}</h2>
    <p class="ko-help" style="margin:-.4rem 0 1rem;">{{ __('oto.guide_help', ['name' => $otherFirst]) }}</p>

    @if ($guide['reasons'])
        <h3>{{ __('oto.guide_why') }}</h3>
        <ul class="ko-timeline" style="margin-bottom:1rem;">
            @foreach ($guide['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach
        </ul>
    @endif
    @if ($guide['services'])
        <h3>{{ __('oto.guide_offers') }}</h3>
        <p class="ko-text" style="margin-bottom:1rem;">{{ $guide['services'] }}</p>
    @endif
    @foreach ([['seeks', 'guide_seeks'], ['clients', 'guide_clients'], ['introduces', 'guide_introduces']] as [$key, $label])
        @if ($guide[$key])
            <h3>{{ __('oto.' . $label) }}</h3>
            <div class="ko-chips" style="margin:.1rem 0 1rem;">
                @foreach ($guide[$key] as $item)<span class="ko-chip">{{ $item }}</span>@endforeach
            </div>
        @endif
    @endforeach

    <h3>{{ __('oto.guide_questions') }}</h3>
    <ol style="margin:.2rem 0 0;padding:0;list-style:none;display:grid;gap:.7rem;">
        @foreach ([1, 2, 3] as $n)
            <li style="display:grid;grid-template-columns:28px minmax(0,1fr);gap:.7rem;align-items:start;">
                <span style="width:28px;height:28px;border-radius:999px;background:rgba(139,197,63,.16);color:#b5e27a;font-weight:900;font-size:.82rem;display:flex;align-items:center;justify-content:center;" aria-hidden="true">{{ $n }}</span>
                <span>
                    <strong style="display:block;">{{ __("oto.guide_q{$n}", ['name' => $otherFirst]) }}</strong>
                    <span class="ko-small ko-muted">{{ __("oto.guide_q{$n}_help", ['name' => $otherFirst]) }}</span>
                </span>
            </li>
        @endforeach
    </ol>
</section>

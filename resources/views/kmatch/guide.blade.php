<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @php
        $levelColor = ['high' => '#8bc53f', 'good' => '#2dd4bf', 'new' => '#94a3b8', 'low' => '#f59e0b'][$reliability['level']] ?? '#94a3b8';
    @endphp

    <style>
        .kg-grid { display:grid; gap:1rem; grid-template-columns:minmax(0,1fr); }
        @media (min-width: 960px) { .kg-grid { grid-template-columns:minmax(0,1.2fr) minmax(0,1fr); } }
        .kg-steps { margin:0; padding:0; list-style:none; display:grid; gap:.7rem; }
        .kg-steps li { display:flex; gap:.7rem; align-items:flex-start; line-height:1.5; }
        .kg-num { flex:0 0 1.8rem; height:1.8rem; border-radius:999px; display:grid; place-items:center; font-weight:700; font-size:.85rem; background:rgba(139,197,63,.15); color:#9ad84a; }
        .kg-bar { height:10px; border-radius:999px; background:rgba(255,255,255,.08); overflow:hidden; margin:.4rem 0 1rem; }
        .kg-bar > span { display:block; height:100%; background:linear-gradient(90deg,#8bc53f,#2dd4bf); }
        .kg-check { margin:0; padding:0; list-style:none; display:grid; gap:.45rem; }
        .kg-check li { display:flex; gap:.55rem; align-items:flex-start; font-size:.92rem; line-height:1.45; }
        .kg-ok { color:#8bc53f; font-weight:700; }
        .kg-ko { color:#f59e0b; font-weight:700; }
        .kg-tips { margin:.4rem 0 0; padding-left:1.1rem; display:grid; gap:.5rem; line-height:1.5; }
        .kg-score { font-size:2.2rem; font-weight:800; line-height:1; }
    </style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>

        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_guide.title') }}</h1>
            <p>{{ __('kmatch_guide.intro') }}</p>
        </div>

        <div class="kg-grid">
            <div style="display:grid;gap:1rem;align-content:start;">
                <section class="km-dark-card km-box" id="ai">
                    <h2>{{ __('kmatch_guide.ai_title') }}</h2>
                    <p class="km-muted">{{ __('kmatch_guide.ai_intro') }}</p>
                    @if ($review)
                        <ol class="kg-tips">
                            @foreach ($review['tips'] as $tip)
                                <li>{{ $tip }}</li>
                            @endforeach
                        </ol>
                        @if (! empty($review['intro']))
                            <p style="margin:1rem 0 .2rem;"><strong style="color:var(--km-text);">{{ __('kmatch_guide.ai_intro_label') }}</strong></p>
                            <p style="margin:0;font-style:italic;">“{{ $review['intro'] }}”</p>
                        @endif
                        <form method="POST" action="{{ route('kmatch.apply') }}" style="margin-top:1rem;" x-data="{ busy: false }" @submit="busy = true">
                            @csrf
                            <button type="submit" class="km-cta-primary" :disabled="busy">
                                <span x-show="!busy">✨ {{ __('kmatch_guide.apply_submit') }}</span>
                                <span x-show="busy" x-cloak>{{ __('kmatch_guide.apply_working') }}</span>
                            </button>
                        </form>
                        <p class="km-help" style="margin-top:.5rem;">{{ __('kmatch_guide.apply_help') }}</p>
                        <p class="km-help" style="margin-top:.8rem;">{{ __('kmatch_guide.ai_cached') }}</p>
                    @elseif ($aiAvailable && $profile)
                        <form method="POST" action="{{ route('kmatch.coach') }}">
                            @csrf
                            <button type="submit" class="km-cta-primary">{{ __('kmatch_guide.ai_submit') }}</button>
                        </form>
                        <p class="km-help" style="margin-top:.5rem;">{{ __('kmatch_guide.ai_privacy') }}</p>
                    @else
                        <p class="km-help">{{ __('kmatch_guide.ai_unavailable') }}</p>
                    @endif
                    @if (! empty($canRestore))
                        <form method="POST" action="{{ route('kmatch.apply.restore') }}" style="margin-top:1rem;">
                            @csrf
                            <button type="submit" class="km-cta-secondary">↩ {{ __('kmatch_guide.restore_submit') }}</button>
                        </form>
                    @endif
                </section>
                <section class="km-dark-card km-box">
                    <h2>{{ __('kmatch_guide.how_title') }}</h2>
                    <ol class="kg-steps">
                        @foreach (['weekly', 'criteria', 'contact', 'deadline', 'stars', 'no_reply', 'reliability'] as $i => $step)
                            <li><span class="kg-num">{{ $i + 1 }}</span><span>{!! __('kmatch_guide.how_' . $step) !!}</span></li>
                        @endforeach
                    </ol>
                </section>

            </div>

            <div style="display:grid;gap:1rem;align-content:start;">
                @if ($check)
                    <section class="km-dark-card km-box">
                        <h2>{{ __('kmatch_guide.profile_title') }}</h2>
                        <div style="display:flex;align-items:baseline;gap:.5rem;">
                            <span class="kg-score">{{ $check['score'] }}</span><span class="km-muted">/ 100</span>
                        </div>
                        <div class="kg-bar"><span style="width: {{ $check['score'] }}%;"></span></div>
                        <ul class="kg-check">
                            @foreach ($check['items'] as $key => $done)
                                <li>
                                    <span class="{{ $done ? 'kg-ok' : 'kg-ko' }}">{{ $done ? '✓' : '!' }}</span>
                                    <span>
                                        <strong style="color:var(--km-text);">{{ __('kmatch_guide.item_' . $key) }}</strong>
                                        @unless ($done) <br><span class="km-muted">{{ __('kmatch_guide.hint_' . $key) }}</span> @endunless
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($check['missing'])
                            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem;">
                                <a href="{{ route('profile.edit') }}" class="km-cta-primary">{{ __('kmatch_guide.profile_cta') }}</a>
                                @if (in_array('clients', $check['missing'], true))
                                    <a href="{{ route('profile.edit') }}#clienti-tipo" class="km-cta-secondary">{{ __('kmatch_guide.clients_cta') }}</a>
                                @endif
                                @if (in_array('slots', $check['missing'], true))
                                    <a href="{{ route('one-to-ones.index') }}" class="km-cta-secondary">{{ __('kmatch_guide.slots_cta') }}</a>
                                @endif
                            </div>
                        @else
                            <p class="km-help" style="margin-top:.8rem;">{{ __('kmatch_guide.profile_complete') }}</p>
                        @endif
                    </section>
                @endif

                <section class="km-dark-card km-box">
                    <h2>{{ __('kmatch_guide.reliability_title') }}</h2>
                    <div style="display:flex;align-items:center;gap:.8rem;margin-bottom:.6rem;">
                        <span class="kg-score" style="color: {{ $levelColor }};">{{ $reliability['score'] }}</span>
                        <span class="km-badge" style="border-color: {{ $levelColor }}; color: {{ $levelColor }};">{{ __('kmatch_guide.level_' . $reliability['level']) }}</span>
                    </div>
                    <ul class="kg-check">
                        <li><span class="kg-ok">+</span><span>{{ trans_choice('kmatch_guide.rel_feedbacks', $reliability['feedbacks'], ['n' => $reliability['feedbacks']]) }}</span></li>
                        <li><span class="kg-ok">+</span><span>{{ trans_choice('kmatch_guide.rel_meetings', $reliability['meetings'], ['n' => $reliability['meetings']]) }}</span></li>
                        @if ($reliability['steps'])
                            <li><span class="kg-ok">+</span><span>{{ trans_choice('kmatch_guide.rel_steps', $reliability['steps'], ['n' => $reliability['steps']]) }}</span></li>
                        @endif
                        @if ($reliability['intros'])
                            <li><span class="kg-ok">+</span><span>{{ trans_choice('kmatch_guide.rel_intros', $reliability['intros'], ['n' => $reliability['intros']]) }}</span></li>
                        @endif
                        <li><span class="{{ $reliability['penalties'] ? 'kg-ko' : 'kg-ok' }}">−</span><span>{{ trans_choice('kmatch_guide.rel_penalties', $reliability['penalties'], ['n' => $reliability['penalties']]) }}</span></li>
                    </ul>
                    <p class="km-help" style="margin-top:.8rem;">{{ __('kmatch_guide.reliability_help') }}</p>
                </section>

                <section class="km-dark-card km-box">
                    <h2>{{ __('kmatch_guide.prefs_title') }}</h2>
                    <p>{{ __('kmatch_guide.prefs_body') }}</p>
                    <a href="{{ route('profile.notifications.edit') }}" class="km-cta-secondary">{{ __('kmatch.prefs_link') }}</a>
                </section>
            </div>
        </div>
    </div>
</x-app-layout>

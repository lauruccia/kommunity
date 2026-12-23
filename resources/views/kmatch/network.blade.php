<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @php($colors = ['first' => '#b5e27a', 'second' => '#5eead4', 'third' => '#93c5fd'])
    <style>
        .kn-counts { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.7rem; margin-bottom:1.6rem; }
        .kn-count { padding:1rem .8rem; text-align:center; text-decoration:none; display:block; }
        .kn-count strong { display:block; font-size:1.9rem; line-height:1.1; color:#b5e27a; }
        .kn-count span { font-size:.85rem; color:var(--km-text-muted); }
        .kn-grid { display:grid; gap:.9rem; grid-template-columns:repeat(auto-fill,minmax(min(100%,290px),1fr)); align-items:start; margin-bottom:1.8rem; }
        .kn-grid .km-box p { margin:.7rem 0; font-size:.9rem; }
        .kn-map { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:1.4rem; align-items:center; margin-bottom:1.6rem; }
        .kn-map svg { display:block; width:100%; max-width:430px; margin:0 auto; }
        .kn-map svg a:hover circle, .kn-map svg a:focus circle { stroke:#fff; stroke-width:2; }
        .kn-map h2 { margin:0 0 .5rem; font-size:.95rem; color:var(--km-text); }
        .kn-bar { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:.15rem .7rem; padding:.45rem 0; color:var(--km-text); text-decoration:none; font-size:.9rem; }
        .kn-bar span:first-child { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .kn-bar i { grid-column:1 / -1; height:5px; border-radius:99px; background:rgba(255,255,255,.1); overflow:hidden; }
        .kn-bar i b { display:block; height:100%; border-radius:99px; background:#5eead4; }
        .kn-bar:hover span:first-child { text-decoration:underline; }
        .kn-filters { display:grid; grid-template-columns:2fr 1fr 1fr auto; gap:.6rem; align-items:end; margin-bottom:.8rem; }
        @media (max-width:820px) { .kn-map { grid-template-columns:minmax(0,1fr); } .kn-filters { grid-template-columns:minmax(0,1fr); } }
        .kn-ask summary::-webkit-details-marker { display:none; }
    </style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_network.title') }}</h1>
            <p>{{ __('kmatch_network.intro') }}</p>
        </div>

        @if ($events->isNotEmpty())
            <div class="km-dark-card km-box" style="margin-bottom:1.2rem;">
                <h2>{{ __('kmatch_events.recent_title') }}</h2>
                <p class="km-muted" style="margin:0 0 .6rem;">{{ __('kmatch_events.recent_text') }}</p>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
                    @foreach ($events as $event)
                        <a href="{{ route('events.show', $event) }}#conosciuti" class="km-cta-secondary">{{ $event->title }} · {{ $event->starts_at->translatedFormat('j F') }}</a>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="kn-counts">
            @foreach (['first', 'second', 'third'] as $circle)
                <a href="#{{ $circle }}" class="km-dark-card kn-count"><strong style="color:{{ $colors[$circle] }};">{{ $totals[$circle] }}</strong><span>{{ __('kmatch_network.' . $circle) }}</span></a>
            @endforeach
        </div>

        @if ($totals['first'] === 0)
            <div class="km-dark-panel km-empty">
                <h2>{{ __('kmatch_network.empty_title') }}</h2>
                <p>{{ __('kmatch_network.empty_text') }}</p>
                <a href="{{ route('kmatch.discover') }}" class="km-cta-primary">{{ __('kmatch_discover.cta') }}</a>
            </div>
        @else
            <section class="km-dark-panel km-box kn-map">
                <svg viewBox="0 0 400 400" role="img" aria-label="{{ __('kmatch_network.map_label') }}">
                    @foreach (['third' => 180, 'second' => 125, 'first' => 68] as $circle => $r)
                        <circle cx="200" cy="200" r="{{ $r }}" fill="{{ $colors[$circle] }}" fill-opacity=".05" stroke="{{ $colors[$circle] }}" stroke-opacity=".35"/>
                    @endforeach
                    @foreach (['third' => [180, 5], 'second' => [125, 7], 'first' => [68, 11]] as $circle => [$r, $dot])
                        @foreach ($map[$circle] as $i => $id)
                            @php($angle = 2 * M_PI * $i / count($map[$circle]) - M_PI / 2 + ['first' => 0, 'second' => .4, 'third' => .8][$circle])
                            <a href="#persona-{{ $id }}">
                                <title>{{ $people->get($id)?->name }}</title>
                                <circle cx="{{ round(200 + $r * cos($angle), 1) }}" cy="{{ round(200 + $r * sin($angle), 1) }}" r="{{ $dot }}" fill="{{ $colors[$circle] }}"/>
                                @if ($circle === 'first')
                                    <text x="{{ round(200 + $r * cos($angle), 1) }}" y="{{ round(204 + $r * sin($angle), 1) }}" text-anchor="middle" font-size="11" font-weight="700" fill="#0b1f14" pointer-events="none">{{ mb_strtoupper(mb_substr((string) $people->get($id)?->name, 0, 1)) }}</text>
                                @endif
                            </a>
                        @endforeach
                    @endforeach
                    <circle cx="200" cy="200" r="24" fill="#8bc53f"/>
                    <text x="200" y="205" text-anchor="middle" font-size="15" font-weight="800" fill="#0b1f14">{{ __('kmatch_network.you') }}</text>
                </svg>
                <div>
                    @if ($totals['second'] === 0)
                        <p class="km-muted" style="margin:0;">{{ __('kmatch_network.second_empty') }}</p>
                    @endif
                    @if ($byProfession->isNotEmpty())
                        <h2>{{ __('kmatch_network.by_profession') }}</h2>
                        @foreach ($byProfession as $id => $row)
                            <a class="kn-bar" href="{{ route('kmatch.network', ['professione' => $id]) }}#second"><span>{{ $row['name'] }}</span><span>{{ $row['n'] }}</span><i><b style="width:{{ round($row['n'] * 100 / $byProfession->max('n')) }}%;"></b></i></a>
                        @endforeach
                    @endif
                    @if ($byFriend)
                        <h2 style="margin-top:1.1rem;">{{ __('kmatch_network.by_friend') }}</h2>
                        @foreach ($byFriend as $id => $n)
                            <a class="kn-bar" href="{{ route('kmatch.network', ['tramite' => $id]) }}#second"><span>{{ $people->get($id)?->name }}</span><span>{{ $n }}</span><i><b style="width:{{ round($n * 100 / max($byFriend)) }}%;"></b></i></a>
                        @endforeach
                    @endif
                </div>
            </section>

            @if (! $isBridge)
                <p class="km-muted" style="margin:0 0 1rem;">{{ __('kmatch_network.bridge_off') }} <a href="{{ route('profile.notifications.edit') }}#presentazioni" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_network.bridge_change') }}</a></p>
            @endif

            <form method="GET" action="{{ route('kmatch.network') }}" class="kn-filters">
                <div class="km-form-row" style="margin:0;"><label for="kn-f-name">{{ __('kmatch_network.filter_name') }}</label>
                    <input id="kn-f-name" type="search" name="nome" maxlength="80" class="km-dark-input" value="{{ $filters['nome'] ?? '' }}"></div>
                <div class="km-form-row" style="margin:0;"><label for="kn-f-prof">{{ __('kmatch_network.filter_profession') }}</label>
                    <select id="kn-f-prof" name="professione" class="km-dark-input"><option value="">{{ __('kmatch_network.filter_all') }}</option>
                        @foreach ($professions as $row)<option value="{{ $row->id }}" @selected((int) ($filters['professione'] ?? 0) === $row->id)>{{ $row->name }}</option>@endforeach</select></div>
                <div class="km-form-row" style="margin:0;"><label for="kn-f-zone">{{ __('kmatch_network.filter_region') }}</label>
                    <select id="kn-f-zone" name="zona" class="km-dark-input"><option value="">{{ __('kmatch_network.filter_all') }}</option>
                        @foreach ($regions as $row)<option value="{{ $row->id }}" @selected((int) ($filters['zona'] ?? 0) === $row->id)>{{ $row->name }}</option>@endforeach</select></div>
                @if ($via)<input type="hidden" name="tramite" value="{{ $via->id }}">@endif
                <button type="submit" class="km-cta-primary" style="justify-content:center;">{{ __('kmatch_network.filter_submit') }}</button>
            </form>
            @if ($filters)
                <p class="km-muted" style="margin:0 0 1.2rem;" role="status">@if ($via){{ __('kmatch_network.filter_via', ['name' => $via->name]) }} · @endif
                    @if (array_sum($counts) === 0){{ __('kmatch_network.filter_none') }} @endif
                    <a href="{{ route('kmatch.network') }}" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_network.filter_reset') }}</a></p>
            @endif

            @foreach (['first', 'second', 'third'] as $circle)
                @continue($filters && $counts[$circle] === 0)
                <p class="km-section-title" id="{{ $circle }}" style="margin-bottom:.2rem;">{{ __('kmatch_network.' . $circle) }}</p>
                <p class="km-muted" style="margin:0 0 .8rem;">{{ __('kmatch_network.' . $circle . ($counts[$circle] ? '_help' : '_empty')) }}</p>
                <div class="kn-grid">
                    @foreach ($circles[$circle] as $id => $link)
                        @continue(! ($person = $people->get($id)))
                        <article class="km-dark-card km-box" id="persona-{{ $id }}">
                            @include('kmatch._network_person', ['person' => $person])
                            @if ($circle === 'first')
                                <p class="km-muted" style="margin-bottom:0;">{{ __('kmatch_network.how_' . $link) }}</p>
                            @elseif ($circle === 'second')
                                @php($via = collect($link)->mapWithKeys(fn ($f) => [$f => $people->get($f)?->name])->filter()->all())
                                <p>{{ __('kmatch_network.reach_via') }} <strong style="color:var(--km-text);">{{ implode(', ', array_slice($via, 0, 3)) }}{{ count($via) > 3 ? ' +' . (count($via) - 3) : '' }}</strong></p>
                                @if ($matches->has($id))
                                    <a href="{{ route('kmatch.show', $matches[$id]) }}" class="km-cta-secondary">{{ __('person_card.open_match') }}</a>
                                @elseif ($requested->has($id))
                                    <span class="km-badge">{{ __('kmatch_network.requested') }}</span>
                                @else
                                    @include('kmatch._ask_intro', ['target' => $person, 'via' => $via])
                                @endif
                            @else
                                <p style="margin-bottom:0;">{{ __('kmatch_network.reach_via') }} <strong style="color:var(--km-text);">{{ $people->get($link[0])?->name }}</strong>, {{ __('kmatch_network.then') }} <strong style="color:var(--km-text);">{{ $people->get($link[1])?->name }}</strong></p>
                            @endif
                        </article>
                    @endforeach
                </div>
                @if ($counts[$circle] > count($circles[$circle]))
                    <p class="km-muted" style="margin:-1rem 0 1.8rem;">{{ __('kmatch_network.more', ['n' => $counts[$circle] - count($circles[$circle])]) }}</p>
                @endif
            @endforeach
        @endif
    </div>
</x-app-layout>

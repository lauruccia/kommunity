<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @php($colors = ['first' => '#b5e27a', 'second' => '#5eead4', 'third' => '#93c5fd'])
    <style>
        /* Stessa larghezza della barra in alto */
        @media (min-width:1024px) { .kn-page { padding-inline:32px; } }
        .kn-hero { display:grid; grid-template-columns:minmax(0,1.15fr) minmax(0,1fr); gap:1.6rem 2.2rem; align-items:center; padding:1.6rem 1.8rem; margin-bottom:1.6rem; }
        .kn-map svg { display:block; width:100%; max-width:500px; margin:0 auto; overflow:visible; }
        .kn-map line { stroke-opacity:.28; transition:stroke-opacity .15s; }
        .kn-map a { cursor:pointer; outline:none; transition:opacity .15s; }
        .kn-map text { pointer-events:none; font-weight:800; }
        .kn-map.is-on svg a, .kn-map.is-on line { opacity:.22; }
        .kn-map.is-on svg .is-path { opacity:1; }
        .kn-map.is-on line.is-path { stroke-opacity:.95; stroke-width:2.5; }
        .kn-map a:focus-visible .kn-ring { stroke:#fff; stroke-width:4; }
        .kn-info { display:flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:.1rem .8rem; min-height:3.4rem; margin:.6rem 0 0; text-align:center; font-size:.9rem; line-height:1.45; color:var(--km-text-muted); }
        .kn-info strong { color:var(--km-text); }
        .kn-info a { color:#b5e27a; font-weight:700; text-decoration:underline; }

        .kn-counts { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.6rem; }
        .kn-count { display:block; padding:.8rem .9rem; border-radius:16px; border:1px solid rgba(255,255,255,.1); border-top:3px solid var(--c); background:rgba(2,11,18,.35); text-decoration:none; transition:background .15s; }
        .kn-count:hover { background:rgba(255,255,255,.07); }
        .kn-count strong { display:block; font-size:1.7rem; font-weight:900; line-height:1.1; color:var(--c); }
        .kn-count span { display:block; margin-top:.2rem; font-size:.82rem; line-height:1.3; color:var(--km-text-muted); }
        .kn-side h2 { margin:1.4rem 0 .6rem; font-size:.95rem; font-weight:800; color:var(--km-text); }
        .kn-tags { display:flex; flex-wrap:wrap; gap:.45rem; }
        .kn-tag { display:inline-flex; align-items:center; gap:.5rem; padding:.4rem .45rem .4rem .8rem; border-radius:999px; border:1px solid rgba(94,234,212,.3); background:rgba(94,234,212,.07); color:var(--km-text); font-size:.86rem; line-height:1.25; text-decoration:none; }
        .kn-tag b { min-width:1.45rem; padding:.1rem .4rem; border-radius:999px; background:rgba(94,234,212,.2); color:#5eead4; font-size:.78rem; text-align:center; }
        .kn-tag:hover, .kn-tag.is-active { border-color:#5eead4; background:rgba(94,234,212,.18); }
        .kn-friends { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%,220px),1fr)); gap:.3rem .6rem; }
        .kn-friend { display:flex; align-items:center; gap:.65rem; min-width:0; padding:.45rem .5rem; border-radius:14px; text-decoration:none; }
        .kn-friend:hover, .kn-friend.is-active { background:rgba(255,255,255,.07); }
        .kn-friend .km-avatar { width:38px; height:38px; font-size:.9rem; }
        .kn-friend > span:last-child { min-width:0; font-size:.8rem; line-height:1.35; color:var(--km-text-muted); }
        .kn-friend strong { display:block; font-size:.9rem; color:var(--km-text); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }

        .kn-filters { display:grid; grid-template-columns:2fr 1fr 1fr auto; gap:.7rem; align-items:end; padding:1rem 1.2rem; margin-bottom:1rem; }
        .kn-filters input, .kn-filters select { font-size:16px; }
        .kn-title { display:flex; align-items:center; gap:.6rem; margin:2rem 0 .2rem; font-size:1.2rem; font-weight:800; letter-spacing:-.01em; color:var(--km-text); scroll-margin-top:90px; }
        .kn-title::before { content:""; width:.7rem; height:.7rem; border-radius:50%; background:var(--c); }
        .kn-title b { padding:.1rem .6rem; border-radius:999px; background:rgba(255,255,255,.09); color:var(--c); font-size:.85rem; }
        .kn-grid { display:grid; gap:.9rem; grid-template-columns:repeat(auto-fill,minmax(min(100%,290px),1fr)); margin-bottom:1.8rem; }
        .kn-person { display:flex; flex-direction:column; border-left:3px solid var(--c); scroll-margin-top:90px; }
        .kn-person p { margin:.7rem 0; font-size:.88rem; }
        .kn-person > .kn-ask, .kn-person > .km-cta-secondary, .kn-person > .km-badge { margin-top:auto; align-self:flex-start; }
        .kn-person > .kn-ask[open] { align-self:stretch; }
        .kn-person:target { box-shadow:0 0 0 2px var(--c); }
        .kn-ask summary::-webkit-details-marker { display:none; }
        @media (max-width:980px) { .kn-hero { grid-template-columns:minmax(0,1fr); } }
        @media (max-width:820px) { .kn-filters { grid-template-columns:minmax(0,1fr); } }
        @media (max-width:560px) { .kn-hero { padding:1rem; } .kn-count { padding:.65rem .6rem; } .kn-count strong { font-size:1.4rem; } .kn-count span { font-size:.76rem; } }
    </style>

    <div class="km-shell km-page kn-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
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

        @if ($totals['first'] === 0)
            <div class="km-dark-panel km-empty">
                <h2>{{ __('kmatch_network.empty_title') }}</h2>
                <p>{{ __('kmatch_network.empty_text') }}</p>
                <a href="{{ route('kmatch.discover') }}" class="km-cta-primary">{{ __('kmatch_discover.cta') }}</a>
            </div>
        @else
            <section class="km-dark-panel kn-hero">
                <div class="kn-map" id="kn-map">
                    <svg viewBox="{{ $map['view'] }}" role="group" aria-label="{{ __('kmatch_network.map_label') }}">
                        @foreach ($map['rings'] as $circle)
                            <circle cx="320" cy="320" r="{{ $map['radius'][$circle] }}" fill="{{ $colors[$circle] }}" fill-opacity=".035" stroke="{{ $colors[$circle] }}" stroke-opacity=".22" stroke-dasharray="3 7"/>
                        @endforeach
                        @foreach ($map['nodes'] as $node)
                            @if ($node['circle'] === 'first')
                                <line x1="320" y1="320" x2="{{ $node['x'] }}" y2="{{ $node['y'] }}" stroke="{{ $colors['first'] }}" stroke-width="2" data-to="{{ $node['id'] }}"/>
                            @endif
                        @endforeach
                        @foreach ($map['lines'] as $line)
                            <line x1="{{ $line['x1'] }}" y1="{{ $line['y1'] }}" x2="{{ $line['x2'] }}" y2="{{ $line['y2'] }}" stroke="{{ $colors[$line['circle']] }}" stroke-width="1.5" data-to="{{ $line['to'] }}"/>
                        @endforeach
                        @foreach ($map['nodes'] as $node)
                            <a href="#persona-{{ $node['id'] }}" data-id="{{ $node['id'] }}" data-via="{{ $node['via'] }}" data-name="{{ $node['name'] }}" data-about="{{ $node['about'] }}" aria-label="{{ $node['name'] }}">
                                <circle cx="{{ $node['x'] }}" cy="{{ $node['y'] }}" r="{{ $node['r'] }}" fill="#12303a"/>
                                @if ($node['photo'])
                                    <clipPath id="kn-c-{{ $node['id'] }}"><circle cx="{{ $node['x'] }}" cy="{{ $node['y'] }}" r="{{ $node['r'] }}"/></clipPath>
                                    <image href="{{ $node['photo'] }}" x="{{ $node['x'] - $node['r'] }}" y="{{ $node['y'] - $node['r'] }}" width="{{ $node['r'] * 2 }}" height="{{ $node['r'] * 2 }}" preserveAspectRatio="xMidYMid slice" clip-path="url(#kn-c-{{ $node['id'] }})"/>
                                @elseif ($node['initials'])
                                    <text x="{{ $node['x'] }}" y="{{ $node['y'] }}" dy=".35em" text-anchor="middle" font-size="{{ round($node['r'] * .72) }}" fill="{{ $colors[$node['circle']] }}">{{ $node['initials'] }}</text>
                                @endif
                                <circle class="kn-ring" cx="{{ $node['x'] }}" cy="{{ $node['y'] }}" r="{{ $node['r'] }}" fill="{{ $node['initials'] ? 'transparent' : $colors[$node['circle']] }}" stroke="{{ $colors[$node['circle']] }}" stroke-width="2.5"/>
                            </a>
                        @endforeach
                        <circle cx="320" cy="320" r="38" fill="#8bc53f"/>
                        <text x="320" y="320" dy=".35em" text-anchor="middle" font-size="22" fill="#0b1f14">{{ __('kmatch_network.you') }}</text>
                    </svg>
                    <p class="kn-info" aria-live="polite" data-hint="{{ __('kmatch_network.map_hint') }}" data-via="{{ __('kmatch_network.reach_via') }}" data-then="{{ __('kmatch_network.then') }}" data-open="{{ __('kmatch_network.map_open') }}"></p>
                </div>

                <div class="kn-side">
                    <div class="kn-counts">
                        @foreach (['first', 'second', 'third'] as $circle)
                            <a href="#{{ $circle }}" class="kn-count" style="--c:{{ $colors[$circle] }};"><strong>{{ $totals[$circle] }}</strong><span>{{ __('kmatch_network.' . $circle) }}</span></a>
                        @endforeach
                    </div>
                    @if ($totals['second'] === 0)
                        <p class="km-muted" style="margin:1.2rem 0 0;">{{ __('kmatch_network.second_empty') }}</p>
                    @endif
                    @if ($byProfession->isNotEmpty())
                        <h2>{{ __('kmatch_network.by_profession') }}</h2>
                        <div class="kn-tags">
                            @foreach ($byProfession as $id => $row)
                                <a class="kn-tag {{ (int) ($filters['professione'] ?? 0) === $id ? 'is-active' : '' }}" href="{{ route('kmatch.network', ['professione' => $id]) }}#second">{{ $row['name'] }} <b>{{ $row['n'] }}</b></a>
                            @endforeach
                        </div>
                    @endif
                    @if ($byFriend)
                        <h2>{{ __('kmatch_network.by_friend') }}</h2>
                        <div class="kn-friends">
                            @foreach ($byFriend as $id => $n)
                                <a class="kn-friend {{ $via?->id === $id ? 'is-active' : '' }}" href="{{ route('kmatch.network', ['tramite' => $id]) }}#second">
                                    @include('kmatch._avatar', ['user' => $people->get($id)])
                                    <span><strong>{{ $people->get($id)?->name }}</strong>{{ trans_choice('kmatch_network.friend_opens', $n, ['n' => $n]) }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>

            @if (! $isBridge)
                <p class="km-muted" style="margin:0 0 1rem;">{{ __('kmatch_network.bridge_off') }} <a href="{{ route('profile.notifications.edit') }}#presentazioni" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_network.bridge_change') }}</a></p>
            @endif

            <form method="GET" action="{{ route('kmatch.network') }}" class="km-dark-card kn-filters">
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
                <h2 class="kn-title" id="{{ $circle }}" style="--c:{{ $colors[$circle] }};">{{ __('kmatch_network.' . $circle) }} <b>{{ $counts[$circle] }}</b></h2>
                <p class="km-muted" style="margin:0 0 .8rem;">{{ __('kmatch_network.' . $circle . ($counts[$circle] ? '_help' : '_empty')) }}</p>
                <div class="kn-grid">
                    @foreach ($circles[$circle] as $id => $link)
                        @continue(! ($person = $people->get($id)))
                        <article class="km-dark-card km-box kn-person" id="persona-{{ $id }}" style="--c:{{ $colors[$circle] }};">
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

    {{-- Il disegno mostra la strada per raggiungere una persona. Senza JavaScript i cerchi portano alla scheda --}}
    <script>
        (function () {
            var map = document.getElementById('kn-map');
            if (!map) return;
            var info = map.querySelector('.kn-info'), nodes = {}, lines = {}, chosen = null;
            map.querySelectorAll('a[data-id]').forEach(function (a) { nodes[a.dataset.id] = a; });
            map.querySelectorAll('line[data-to]').forEach(function (l) { lines[l.dataset.to] = l; });
            var add = function (tag, text) { var el = document.createElement(tag); el.textContent = text; info.appendChild(el); return el; };
            var show = function (id) {
                map.querySelectorAll('.is-path').forEach(function (el) { el.classList.remove('is-path'); });
                map.classList.toggle('is-on', !!id);
                info.textContent = '';
                if (!id) { add('span', info.dataset.hint); return; }
                var node = nodes[id].dataset, names = [];
                for (var step = id; step && nodes[step]; step = nodes[step].dataset.via) {
                    nodes[step].classList.add('is-path');
                    if (lines[step]) lines[step].classList.add('is-path');
                    if (step !== id) names.unshift(nodes[step].dataset.name);
                }
                add('strong', node.name);
                if (node.about) add('span', node.about);
                if (names.length) add('span', info.dataset.via + ' ' + names.join(', ' + info.dataset.then + ' '));
                if (document.getElementById('persona-' + id)) add('a', info.dataset.open).href = '#persona-' + id;
            };
            Object.keys(nodes).forEach(function (id) {
                nodes[id].addEventListener('mouseenter', function () { show(id); });
                nodes[id].addEventListener('mouseleave', function () { show(chosen); });
                nodes[id].addEventListener('focus', function () { show(id); });
                nodes[id].addEventListener('click', function (e) { e.preventDefault(); chosen = chosen === id ? null : id; show(chosen); });
            });
            show(null);
        })();
    </script>
</x-app-layout>

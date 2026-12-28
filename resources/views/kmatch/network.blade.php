<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @php
        $colors = ['first' => '#b5e27a', 'second' => '#5eead4', 'third' => '#93c5fd'];
        // Indirizzo della pagina con i filtri attuali e, se serve, qualcosa di diverso
        $url = fn (array $with = []) => route('kmatch.network', array_filter($with + $filters + ['livello' => $levels[$level]])) . '#elenco';
        $names = fn (array $ids) => collect($ids)->mapWithKeys(fn ($id) => [$id => $people->get($id)?->name])->filter()->all();
    @endphp
    <style>
        /* Stessa larghezza della barra in alto */
        @media (min-width:1024px) { .kn-page { padding-inline:32px; } }
        .kn-hero { display:grid; grid-template-columns:minmax(0,1.15fr) minmax(0,1fr); gap:1.6rem 2.2rem; align-items:center; padding:1.6rem 1.8rem; margin-bottom:1.6rem; }
        .kn-map svg { display:block; width:100%; max-width:480px; margin:0 auto; }
        .kn-map line { stroke-opacity:.35; }
        .kn-map svg a { cursor:pointer; outline:none; transition:opacity .15s; }
        .kn-map text { pointer-events:none; font-weight:800; }
        .kn-map .kn-label { font-size:14px; font-weight:700; fill:var(--km-text); paint-order:stroke; stroke:#0f252c; stroke-width:4px; stroke-linejoin:round; }
        .kn-map.is-on .kn-near a:not(.is-path), .kn-map.is-on .kn-near line:not(.is-path) { opacity:.25; }
        .kn-map line.is-path { stroke-opacity:.95; stroke-width:2.5; }
        .kn-map a:focus-visible .kn-ring, .kn-map a.is-chosen .kn-ring { stroke:#fff; stroke-width:4; }
        .kn-info { display:flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:.1rem .8rem; min-height:3.4rem; margin:.6rem 0 0; text-align:center; font-size:.9rem; line-height:1.45; color:var(--km-text-muted); }
        .kn-info strong { color:var(--km-text); }
        .kn-info a { color:#b5e27a; font-weight:700; text-decoration:underline; }

        .kn-side h2 { margin:0 0 .6rem; font-size:.95rem; font-weight:800; color:var(--km-text); }
        .kn-side h2:not(:first-child) { margin-top:1.4rem; }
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

        .kn-filters { display:grid; grid-template-columns:1.6fr 1fr 1fr 1fr auto; gap:.7rem; align-items:end; padding:1rem 1.2rem; margin-bottom:1rem; scroll-margin-top:90px; }
        .kn-filters input, .kn-filters select { font-size:16px; }
        .kn-tabs { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.6rem; margin:0 0 1rem; }
        .kn-tab { display:flex; align-items:center; gap:.7rem; min-width:0; padding:.75rem 1rem; border-radius:16px; border:1px solid rgba(255,255,255,.1); background:rgba(2,11,18,.35); color:var(--km-text-muted); font-size:.92rem; font-weight:700; line-height:1.25; text-decoration:none; transition:background .15s; }
        .kn-tab strong { font-size:1.45rem; font-weight:900; line-height:1; color:var(--c); }
        a.kn-tab:hover { background:rgba(255,255,255,.07); }
        .kn-tab.is-active { border-color:var(--c); background:rgba(255,255,255,.08); box-shadow:inset 0 -3px 0 var(--c); color:var(--km-text); }
        .kn-tab.is-empty { opacity:.5; }
        .kn-title { margin:1.4rem 0 .15rem; font-size:1.1rem; font-weight:800; letter-spacing:-.01em; color:var(--km-text); }
        .kn-grid { display:grid; gap:.9rem; grid-template-columns:repeat(auto-fill,minmax(min(100%,320px),1fr)); margin:.8rem 0 1.6rem; }
        .kn-person { display:flex; flex-direction:column; border-left:3px solid var(--c); }
        .kn-person p { margin:.6rem 0 0; font-size:.88rem; line-height:1.45; }
        .kn-person .kn-why { color:var(--km-text); }
        .kn-person > .kn-ask { margin-top:auto; padding-top:.8rem; }
        .kn-list { margin:.8rem 0 0; padding:0; list-style:none; border:1px solid rgba(255,255,255,.1); border-radius:18px; background:rgba(2,11,18,.35); }
        .kn-row { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem 1.2rem; padding:.6rem 1rem; }
        .kn-row + .kn-row { border-top:1px solid rgba(255,255,255,.08); }
        .kn-row > :first-child { flex:1 1 300px; }
        .kn-row > .kn-how { flex:1 1 240px; min-width:0; font-size:.86rem; line-height:1.4; color:var(--km-text-muted); }
        .kn-how strong { color:var(--km-text); }
        .kn-how a { color:#b5e27a; text-decoration:underline; }
        .kn-row > .kn-do { flex:0 0 auto; min-width:190px; display:flex; justify-content:flex-end; }
        .kn-row:has(.kn-ask[open]) > .kn-do { flex:1 0 100%; display:block; }
        .kn-row .km-avatar { width:42px; height:42px; font-size:.95rem; }
        .kn-row .km-cta-secondary { padding:.45rem .8rem; font-size:.86rem; }
        .kn-more { display:flex; justify-content:center; margin:1rem 0 0; }
        .kn-ask summary::-webkit-details-marker { display:none; }
        @media (max-width:980px) { .kn-hero { grid-template-columns:minmax(0,1fr); } }
        @media (max-width:1100px) { .kn-filters { grid-template-columns:repeat(2,minmax(0,1fr)); } .kn-filters button { grid-column:1/-1; } }
        @media (max-width:560px) {
            .kn-hero { padding:1rem; }
            .kn-friend:nth-child(n+4) { display:none; }
            .kn-filters > :first-child { grid-column:1/-1; }
            .kn-filters > :nth-child(4) { grid-column:1/-1; }
            .kn-tabs { gap:.4rem; }
            .kn-tab { flex-direction:column; align-items:flex-start; gap:.3rem; padding:.65rem .6rem; font-size:.76rem; }
            .kn-row { padding:.75rem .8rem; }
            .kn-row > :first-child, .kn-row > .kn-how, .kn-row > .kn-do { flex:1 1 100%; }
            .kn-row > .kn-do { justify-content:flex-start; }
            .kn-row > .kn-do:empty { display:none; }
        }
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
                        <g class="kn-far"></g>
                        <g class="kn-near">
                            @foreach ($map['nodes'] as $node)
                                <line x1="320" y1="320" x2="{{ $node['x'] }}" y2="{{ $node['y'] }}" stroke="{{ $colors['first'] }}" stroke-width="2" data-to="{{ $node['id'] }}"/>
                            @endforeach
                            @foreach ($map['nodes'] as $node)
                                <a href="{{ $node['opens'] ? route('kmatch.network', ['tramite' => $node['id'], 'livello' => 2]) : route('kmatch.network', ['nome' => $node['name'], 'livello' => 1]) }}#elenco" data-id="{{ $node['id'] }}" data-angle="{{ $node['angle'] }}" data-name="{{ $node['name'] }}" data-about="{{ $node['about'] }}"
                                    data-opens="{{ $node['opens'] ? trans_choice('kmatch_network.friend_opens', $node['opens'], ['n' => $node['opens']]) : __('kmatch_network.map_none') }}" aria-label="{{ $node['name'] }}">
                                    <circle cx="{{ $node['x'] }}" cy="{{ $node['y'] }}" r="{{ $node['r'] }}" fill="#12303a"/>
                                    @if ($node['photo'])
                                        <clipPath id="kn-c-{{ $node['id'] }}"><circle cx="{{ $node['x'] }}" cy="{{ $node['y'] }}" r="{{ $node['r'] }}"/></clipPath>
                                        <image href="{{ $node['photo'] }}" x="{{ $node['x'] - $node['r'] }}" y="{{ $node['y'] - $node['r'] }}" width="{{ $node['r'] * 2 }}" height="{{ $node['r'] * 2 }}" preserveAspectRatio="xMidYMid slice" clip-path="url(#kn-c-{{ $node['id'] }})"/>
                                    @else
                                        <text x="{{ $node['x'] }}" y="{{ $node['y'] }}" dy=".35em" text-anchor="middle" font-size="{{ round($node['r'] * .66) }}" fill="{{ $colors['first'] }}">{{ $node['initials'] }}</text>
                                    @endif
                                    <circle class="kn-ring" cx="{{ $node['x'] }}" cy="{{ $node['y'] }}" r="{{ $node['r'] }}" fill="transparent" stroke="{{ $colors['first'] }}" stroke-width="2.5"/>
                                    @if ($node['opens'])
                                        <circle cx="{{ $node['x'] + $node['r'] * .74 }}" cy="{{ $node['y'] - $node['r'] * .74 }}" r="13" fill="{{ $colors['second'] }}" stroke="#0f252c" stroke-width="2"/>
                                        <text x="{{ $node['x'] + $node['r'] * .74 }}" y="{{ $node['y'] - $node['r'] * .74 }}" dy=".35em" text-anchor="middle" font-size="{{ $node['opens'] > 99 ? 11 : 13 }}" fill="#07231f">{{ $node['opens'] }}</text>
                                    @endif
                                    <text class="kn-label" x="{{ $node['x'] }}" y="{{ $node['y'] + $node['r'] + 16 }}" text-anchor="middle">{{ \Illuminate\Support\Str::limit(explode(' ', trim($node['name']))[0], 11, '…') }}</text>
                                </a>
                            @endforeach
                            @if ($more = $map['more'])
                                <a href="{{ route('kmatch.network', ['livello' => 1]) }}#elenco" aria-label="{{ __('kmatch_network.map_more', ['n' => $more['n']]) }}">
                                    <circle class="kn-ring" cx="{{ $more['x'] }}" cy="{{ $more['y'] }}" r="{{ $more['r'] }}" fill="#12303a" stroke="{{ $colors['first'] }}" stroke-width="2.5" stroke-dasharray="4 4"/>
                                    <text x="{{ $more['x'] }}" y="{{ $more['y'] }}" dy=".35em" text-anchor="middle" font-size="16" fill="{{ $colors['first'] }}">+{{ $more['n'] }}</text>
                                </a>
                            @endif
                            <circle class="kn-me" cx="320" cy="320" r="38" fill="#8bc53f"/>
                            <text x="320" y="320" dy=".35em" text-anchor="middle" font-size="22" fill="#0b1f14">{{ __('kmatch_network.you') }}</text>
                        </g>
                    </svg>
                    <p class="kn-info" aria-live="polite">{{ __('kmatch_network.map_hint') }}</p>
                </div>

                <div class="kn-side">
                    @if ($totals['second'] === 0)
                        <p class="km-muted" style="margin:0;">{{ __('kmatch_network.second_empty') }}</p>
                    @endif
                    @if ($byProfession->isNotEmpty())
                        <h2>{{ __('kmatch_network.by_profession') }}</h2>
                        <div class="kn-tags">
                            @foreach ($byProfession as $id => $row)
                                <a class="kn-tag {{ (int) ($filters['professione'] ?? 0) === $id ? 'is-active' : '' }}" href="{{ route('kmatch.network', ['professione' => $id, 'livello' => 2]) }}#elenco">{{ $row['name'] }} <b>{{ $row['n'] }}</b></a>
                            @endforeach
                        </div>
                    @endif
                    @if ($byFriend)
                        <h2>{{ __('kmatch_network.by_friend') }}</h2>
                        <div class="kn-friends">
                            @foreach ($byFriend as $id => $n)
                                <a class="kn-friend {{ (int) ($filters['tramite'] ?? 0) === $id ? 'is-active' : '' }}" href="{{ route('kmatch.network', ['tramite' => $id, 'livello' => 2]) }}#elenco">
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

            <form method="GET" action="{{ route('kmatch.network') }}#elenco" class="km-dark-card kn-filters" id="elenco">
                <div class="km-form-row" style="margin:0;"><label for="kn-f-name">{{ __('kmatch_network.filter_name') }}</label>
                    <input id="kn-f-name" type="search" name="nome" maxlength="80" class="km-dark-input" value="{{ $filters['nome'] ?? '' }}"></div>
                <div class="km-form-row" style="margin:0;"><label for="kn-f-prof">{{ __('kmatch_network.filter_profession') }}</label>
                    <select id="kn-f-prof" name="professione" class="km-dark-input"><option value="">{{ __('kmatch_network.filter_all') }}</option>
                        @foreach ($professions as $row)<option value="{{ $row->id }}" @selected((int) ($filters['professione'] ?? 0) === $row->id)>{{ $row->name }}</option>@endforeach</select></div>
                <div class="km-form-row" style="margin:0;"><label for="kn-f-zone">{{ __('kmatch_network.filter_region') }}</label>
                    <select id="kn-f-zone" name="zona" class="km-dark-input"><option value="">{{ __('kmatch_network.filter_all') }}</option>
                        @foreach ($regions as $row)<option value="{{ $row->id }}" @selected((int) ($filters['zona'] ?? 0) === $row->id)>{{ $row->name }}</option>@endforeach</select></div>
                <div class="km-form-row" style="margin:0;"><label for="kn-f-via">{{ __('kmatch_network.filter_through') }}</label>
                    <select id="kn-f-via" name="tramite" class="km-dark-input"><option value="">{{ __('kmatch_network.filter_anyone') }}</option>
                        @foreach ($people->only(array_keys($opens))->sortBy('name') as $row)<option value="{{ $row->id }}" @selected((int) ($filters['tramite'] ?? 0) === $row->id)>{{ $row->name }}</option>@endforeach</select></div>
                <input type="hidden" name="livello" value="{{ $levels[$level] }}">
                <button type="submit" class="km-cta-primary" style="justify-content:center;">{{ __('kmatch_network.filter_submit') }}</button>
            </form>
            @if ($filters)
                <p class="km-muted" style="margin:0 0 1rem;" role="status">@if (array_sum($counts) === 0){{ __('kmatch_network.filter_none') }} @endif
                    <a href="{{ route('kmatch.network', ['livello' => $levels[$level]]) }}#elenco" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_network.filter_reset') }}</a></p>
            @endif

            <nav class="kn-tabs" aria-label="{{ __('kmatch_network.levels_label') }}">
                @foreach ($levels as $name => $number)
                    @if ($filters && $counts[$name] === 0)
                        <span class="kn-tab is-empty" style="--c:{{ $colors[$name] }};"><strong>0</strong> {{ __('kmatch_network.' . $name) }}</span>
                    @else
                        <a href="{{ $url(['livello' => $number]) }}" class="kn-tab {{ $name === $level ? 'is-active' : '' }}" style="--c:{{ $colors[$name] }};" @if ($name === $level) aria-current="page" @endif><strong>{{ $counts[$name] }}</strong> {{ __('kmatch_network.' . $name) }}</a>
                    @endif
                @endforeach
            </nav>

            @if (! $filters || $counts[$level])
                <p class="km-muted" style="margin:0;">{{ __('kmatch_network.' . $level . ($counts[$level] ? '_help' : '_empty')) }}</p>
            @endif

            @if ($suggested)
                <h2 class="kn-title">{{ __('kmatch_network.suggested') }}</h2>
                <p class="km-muted" style="margin:0;">{{ __('kmatch_network.suggested_help') }}</p>
                <div class="kn-grid">
                    @foreach ($suggested as $id => $row)
                        @php($via = $names($row['friends']))
                        <article class="km-dark-card km-box kn-person" style="--c:{{ $colors['second'] }};">
                            @include('kmatch._network_person', ['person' => $people[$id]])
                            <p class="kn-why">{{ __('kmatch.reason_' . $row['reason']['key'], ['name' => explode(' ', trim($people[$id]->name))[0]] + $row['reason']['params']) }}</p>
                            <p class="km-muted">@include('kmatch._network_via')</p>
                            @include('kmatch._ask_intro', ['target' => $people[$id]])
                        </article>
                    @endforeach
                </div>
                @if ($rows)<h2 class="kn-title">{{ __('kmatch_network.others') }}</h2>@endif
            @endif

            @if ($rows)
                <ul class="kn-list" id="kn-list">
                    @foreach ($rows as $id => $link)
                        @php($via = $level === 'second' ? $names($link) : [])
                        <li class="kn-row">
                            @include('kmatch._network_person', ['person' => $people[$id]])
                            <div class="kn-how">
                                @if ($level === 'first')
                                    {{ __('kmatch_network.how_' . $link) }}
                                    @if ($n = $opens[$id] ?? 0) · <a href="{{ route('kmatch.network', ['tramite' => $id, 'livello' => 2]) }}#elenco">{{ trans_choice('kmatch_network.friend_opens', $n, ['n' => $n]) }}</a>@endif
                                @elseif ($level === 'second')
                                    @include('kmatch._network_via')
                                @else
                                    {{ __('kmatch_network.reach_via') }} <strong>{{ $people->get($link[0])?->name }}</strong>, {{ __('kmatch_network.then') }} <strong>{{ $people->get($link[1])?->name }}</strong>
                                @endif
                            </div>
                            @if ($level === 'second')
                                <div class="kn-do">
                                    @if ($matches->has($id))
                                        <a href="{{ route('kmatch.show', $matches[$id]) }}" class="km-cta-secondary">{{ __('person_card.open_match') }}</a>
                                    @elseif ($requested->has($id))
                                        <span class="km-badge">{{ __('kmatch_network.requested') }}</span>
                                    @else
                                        @include('kmatch._ask_intro', ['target' => $people[$id]])
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($left)
                    <p class="kn-more" id="kn-more"><a href="{{ $url(['mostra' => $next]) }}" class="km-cta-secondary">{{ __('kmatch_network.show_more', ['n' => min($left, $perPage)]) }}</a></p>
                @endif
            @endif
        @endif
    </div>

    {{-- Toccando chi conosci compaiono le persone che può presentarti. Senza JavaScript si apre l'elenco --}}
    <script>
        (function () {
            var map = document.getElementById('kn-map');
            if (!map) return;
            var svg = map.querySelector('svg'), far = map.querySelector('.kn-far'), info = map.querySelector('.kn-info');
            var opens = {{ Js::from((object) $map['opens']) }}, others = {{ Js::from((object) $map['others']) }};
            var text = {{ Js::from(['hint' => __('kmatch_network.map_hint'), 'all' => __('kmatch_network.map_all'), 'ask' => __('kmatch_network.map_ask'), 'via' => __('kmatch_network.reach_via')]) }};
            var page = {{ Js::from(route('kmatch.network')) }}, near = svg.getAttribute('viewBox').split(' ').map(Number), wide = [18, 18, 604, 604];
            var color = {{ Js::from($colors['second']) }}, radius = {{ \App\Services\KMatch\NetworkMap::RADIUS['second'] }}, r = 28, chosen = null, timer = null;

            var make = function (parent, tag, attrs) {
                var el = document.createElementNS('http://www.w3.org/2000/svg', tag);
                Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
                return parent.appendChild(el);
            };
            var say = function (parts) {
                info.textContent = '';
                parts.forEach(function (part) {
                    if (!part) return;
                    var el = info.appendChild(document.createElement(part.tag || 'span'));
                    el.textContent = part.text;
                    if (part.href) el.href = part.href;
                });
            };
            var zoom = function (to) {
                cancelAnimationFrame(timer);
                var from = svg.getAttribute('viewBox').split(' ').map(Number), start = null;
                if (matchMedia('(prefers-reduced-motion: reduce)').matches) { svg.setAttribute('viewBox', to.join(' ')); return; }
                var step = function (now) {
                    start = start || now;
                    var t = Math.min(1, (now - start) / 220);
                    svg.setAttribute('viewBox', from.map(function (v, i) { return v + (to[i] - v) * t; }).join(' '));
                    if (t < 1) timer = requestAnimationFrame(step);
                };
                timer = requestAnimationFrame(step);
            };
            var aboutFriend = function (node) {
                say([{ tag: 'strong', text: node.dataset.name }, node.dataset.about && { text: node.dataset.about }, { text: node.dataset.opens },
                    opens[node.dataset.id].length && { tag: 'a', text: text.all, href: node.getAttribute('href') }]);
            };
            var draw = function (node) {
                var ids = opens[node.dataset.id], middle = Number(node.dataset.angle), ring = node.querySelector('.kn-ring');
                ids.forEach(function (id, i) {
                    var p = others[id], angle = middle + (i - (ids.length - 1) / 2) * .27;
                    var x = 320 + radius * Math.cos(angle), y = 320 + radius * Math.sin(angle);
                    make(far, 'line', { x1: ring.getAttribute('cx'), y1: ring.getAttribute('cy'), x2: x, y2: y, stroke: color, 'stroke-width': 1.5 });
                    var a = make(far, 'a', { href: page + '?livello=2&nome=' + encodeURIComponent(p.name) + '#elenco', 'aria-label': p.name });
                    make(a, 'circle', { cx: x, cy: y, r: r, fill: '#12303a' });
                    if (p.photo) {
                        make(make(a, 'clipPath', { id: 'kn-f-' + id }), 'circle', { cx: x, cy: y, r: r });
                        make(a, 'image', { href: p.photo, x: x - r, y: y - r, width: r * 2, height: r * 2, preserveAspectRatio: 'xMidYMid slice', 'clip-path': 'url(#kn-f-' + id + ')' });
                    } else {
                        make(a, 'text', { x: x, y: y, dy: '.35em', 'text-anchor': 'middle', 'font-size': 18, fill: color }).textContent = p.initials;
                    }
                    make(a, 'circle', { 'class': 'kn-ring', cx: x, cy: y, r: r, fill: 'transparent', stroke: color, 'stroke-width': 2.5 });
                    a.addEventListener('click', function (e) {
                        e.preventDefault();
                        far.querySelectorAll('.is-chosen').forEach(function (el) { el.classList.remove('is-chosen'); });
                        a.classList.add('is-chosen');
                        say([{ tag: 'strong', text: p.name }, p.about && { text: p.about }, { text: text.via + ' ' + node.dataset.name }, { tag: 'a', text: text.ask, href: a.getAttribute('href') }]);
                    });
                });
                // Le linee restano sotto le foto
                far.querySelectorAll('line').forEach(function (l) { far.insertBefore(l, far.firstChild); });
            };
            var show = function (node) {
                chosen = node;
                far.textContent = '';
                map.querySelectorAll('.is-path').forEach(function (el) { el.classList.remove('is-path'); });
                map.classList.toggle('is-on', !!node);
                if (!node) { say([{ text: text.hint }]); zoom(near); return; }
                node.classList.add('is-path');
                map.querySelector('line[data-to="' + node.dataset.id + '"]').classList.add('is-path');
                aboutFriend(node);
                draw(node);
                zoom(opens[node.dataset.id].length ? wide : near);
            };
            map.querySelectorAll('.kn-near a[data-id]').forEach(function (node) {
                node.addEventListener('click', function (e) { e.preventDefault(); show(chosen === node ? null : node); });
            });
            map.querySelector('.kn-me').addEventListener('click', function () { show(null); });
        })();

        // "Mostra altri" aggiunge le righe sotto, senza ricaricare la pagina
        document.addEventListener('click', function (e) {
            var link = e.target.closest('#kn-more a');
            if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
            e.preventDefault();
            if (link.getAttribute('aria-busy')) return;
            link.setAttribute('aria-busy', 'true');
            fetch(link.href, { credentials: 'same-origin' }).then(function (res) {
                if (!res.ok) throw new Error(res.status);
                return res.text();
            }).then(function (html) {
                var fresh = new DOMParser().parseFromString(html, 'text/html'), list = document.getElementById('kn-list');
                var rows = fresh.querySelectorAll('#kn-list > li'), had = list.children.length, more = fresh.getElementById('kn-more');
                if (rows.length <= had) throw new Error('empty');
                for (var i = had; i < rows.length; i++) list.appendChild(document.importNode(rows[i], true));
                history.replaceState(null, '', link.href);
                var box = document.getElementById('kn-more');
                if (more) box.replaceWith(document.importNode(more, true)); else box.remove();
                var first = list.children[had].querySelector('a, summary');
                if (first) first.focus({ preventScroll: true });
            }).catch(function () { location.href = link.href; });
        });
    </script>
</x-app-layout>

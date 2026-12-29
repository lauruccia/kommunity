{{--
    Menu laterale (utenti loggati). Incluso da layouts/navigation dentro lo stesso x-data,
    quindi "open" apre/chiude il cassetto su mobile.
    Larghezze: ≥1280px completo · 1024–1279px solo icone · <1024px cassetto.
    Gli stili sono qui (non in kommunity.css) così vanno online con il solo "Update from Remote".
--}}
@php
    $kmSideGroups = [
        // Senza titolo: sempre in vista, le altre sezioni si aprono con un clic
        null            => ['dashboard', 'subscription'],
        'nav.group_network'       => ['directory', 'kmatch', 'one_to_one', 'contacts', 'qr_card'],
        'nav.group_activity'      => ['events', 'board', 'referrals', 'forum'],
        'nav.group_communication' => ['messages', 'planet_chat'],
        'nav.group_leader'        => ['planet_admin', 'discount_codes', 'leader_stats'],
        'nav.group_account'       => ['faq'],
    ];
    $kmSideIcons = [
        'dashboard'    => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'directory'    => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'kmatch'       => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
        'one_to_one'   => '<path d="M17 3l4 4-4 4"/><path d="M21 7H9"/><path d="M7 21l-4-4 4-4"/><path d="M3 17h12"/>',
        'events'       => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'referrals'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
        'forum'        => '<path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/>',
        'messages'     => '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><path d="M22 6l-10 7L2 6"/>',
        'planet_chat'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'faq'          => '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
        'subscription' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'board'        => '<path d="M9 4h6l-1 5 3 3H7l3-3z"/><path d="M12 12v8"/>',
        'qr_card'      => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
        'planet_admin' => '<circle cx="12" cy="12" r="6"/><path d="M3 16c-1.5 2.5-1 4 1 4 3.5 0 9-3.5 13-8s5.5-8 3.5-8.5c-1-.3-2.7.3-4.5 1.500"/>',
        'discount_codes' => '<path d="M20 12l-8 8-9-9V3h8z"/><path d="M7.500 7.500h.01"/>',
        'leader_stats' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-6"/>',
        'contacts'     => '<rect x="4" y="2" width="16" height="20" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M7 18a5 5 0 0 1 10 0"/><path d="M2 7h2M2 12h2M2 17h2"/>',
    ];
    // Voci abilitate non previste nei gruppi: finiscono in Account
    $kmSideKnown = collect($kmSideGroups)->flatten()->all();
    $kmSideGroups['nav.group_account'] = array_merge(
        $kmSideGroups['nav.group_account'],
        array_values(array_diff(array_keys($memberNavigationItems), $kmSideKnown))
    );
@endphp

<style>
    .km-side { position: fixed; top: 0; left: 0; bottom: 0; width: 248px; z-index: 60; display: flex; flex-direction: column;
        background: linear-gradient(180deg, #06141c 0%, #020b12 100%); border-right: 1px solid rgba(255,255,255,.07);
        color: #cbd5e1; transition: transform .22s cubic-bezier(.4,0,.2,1), width .22s cubic-bezier(.4,0,.2,1); }
    .km-side-brand { display: flex; align-items: center; gap: .65rem; padding: 1.3rem 1rem 1.1rem; text-decoration: none; }
    .km-side-brand-mark { width: 40px; height: 40px; flex-shrink: 0; border-radius: 12px; background: #fff; display: flex; align-items: center; justify-content: center; }
    .km-side-brand-mark img { width: 26px; height: 26px; object-fit: contain; }
    .km-side-brand-name { font-weight: 700; font-size: 1.08rem; color: #f8fafc; letter-spacing: -.01em; line-height: 1.1; }
    .km-side-brand-kicker { font-size: .55rem; letter-spacing: .07em; text-transform: uppercase; color: #8bc53f; margin-top: .15rem; white-space: nowrap; }
    /* Scorre solo su schermi molto bassi, senza barra visibile */
    .km-side-scroll { flex: 1; overflow-y: auto; padding: .3rem .75rem .8rem; scrollbar-width: none; -ms-overflow-style: none; }
    .km-side-scroll::-webkit-scrollbar { display: none; }
    .km-side-group { margin-top: .55rem; }
    .km-side-group-title { padding: 0 .75rem .4rem; font-size: .64rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: rgba(203,213,225,.45); white-space: nowrap; }
    /* Sezioni a fisarmonica: clic sul titolo per aprire/chiudere */
    .km-side-group-head { display: flex; align-items: center; justify-content: space-between; width: 100%; padding: .45rem .75rem; border: 0; border-radius: 10px;
        background: none; cursor: pointer; font: inherit; font-size: .64rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase;
        color: rgba(203,213,225,.5); white-space: nowrap; transition: background .2s, color .2s; }
    .km-side-group-head:hover { background: rgba(255,255,255,.04); color: rgba(226,232,240,.85); }
    .km-side-group-head .km-side-group-dot { display: none; width: 6px; height: 6px; border-radius: 50%; background: #8bc53f; margin-left: .45rem; }
    .km-side-group.is-collapsed.has-active .km-side-group-dot { display: inline-block; }
    .km-side-group-chev { width: 14px; height: 14px; fill: none; stroke: currentColor; stroke-width: 2.2; stroke-linecap: round; stroke-linejoin: round; transition: transform .22s; flex-shrink: 0; }
    .km-side-group.is-collapsed .km-side-group-chev { transform: rotate(-90deg); }
    .km-side-group-links { display: grid; grid-template-rows: 1fr; transition: grid-template-rows .22s cubic-bezier(.4,0,.2,1); }
    .km-side-group-links > div { overflow: hidden; min-height: 0; }
    .km-side-group.is-collapsed .km-side-group-links { grid-template-rows: 0fr; }
    .km-side-link { position: relative; display: flex; align-items: center; gap: .8rem; min-height: 40px; padding: .5rem .75rem; margin-bottom: 2px;
        border-radius: 12px; font-size: .92rem; font-weight: 500; color: #cbd5e1; text-decoration: none; white-space: nowrap;
        transition: background .22s cubic-bezier(.4,0,.2,1), color .22s cubic-bezier(.4,0,.2,1); }
    .km-side-link svg { width: 20px; height: 20px; flex-shrink: 0; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; opacity: .85; }
    .km-side-link:hover { background: rgba(255,255,255,.06); color: #fff; }
    .km-side-link.is-active { background: rgba(139,197,63,.15); color: #fff; font-weight: 600; }
    .km-side-link.is-active svg { color: #8bc53f; opacity: 1; }
    .km-side-link.is-active::before { content: ""; position: absolute; left: -.75rem; top: 9px; bottom: 9px; width: 3px; border-radius: 0 3px 3px 0; background: #8bc53f; }
    .km-side-acc { border-top: 1px solid rgba(255,255,255,.08); padding: .6rem .75rem .9rem; }
    .km-side-acc-links { padding-bottom: .4rem; }
    .km-side-acc button.km-side-link { width: 100%; background: none; border: 0; cursor: pointer; font: inherit; text-align: left; }
    .km-side-me { display: flex; align-items: center; gap: .7rem; width: 100%; padding: .5rem .55rem; border: 0; border-radius: 12px; background: none; color: #e2e8f0; cursor: pointer; font: inherit; text-align: left; transition: background .22s; }
    .km-side-me:hover { background: rgba(255,255,255,.06); }
    .km-side-me-avatar { width: 34px; height: 34px; flex-shrink: 0; border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center;
        background: rgba(139,197,63,.18); color: #9ad84a; font-weight: 700; font-size: .8rem; border: 1px solid rgba(139,197,63,.35); }
    .km-side-me-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .km-side-me-text { min-width: 0; flex: 1; line-height: 1.2; }
    .km-side-me-text strong { display: block; font-size: .88rem; color: #f8fafc; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .km-side-me-text small { font-size: .72rem; color: rgba(203,213,225,.55); }
    .km-side-me-chev { width: 16px; height: 16px; flex-shrink: 0; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; opacity: .6; transition: transform .22s; }
    .km-side-mobile-only { display: none; }
    .km-side-lang { display: flex; gap: .5rem; padding: .4rem .75rem; }
    .km-side-lang a { flex: 1; text-align: center; padding: .45rem; border-radius: 10px; font-size: .82rem; background: rgba(255,255,255,.06); color: #cbd5e1; text-decoration: none; }
    .km-side-lang a.is-active { background: #8bc53f; color: #020b12; font-weight: 700; }
    .km-side-backdrop { position: fixed; inset: 0; z-index: 55; background: rgba(2,11,18,.55); backdrop-filter: blur(3px); }

    /* spazio per il menu a sinistra */
    .km-with-sidebar { padding-left: 248px; }
    /* .km-shell in app.css usa il trucco "w-screen + translate" che ignora il menu: qui lo centriamo nello spazio rimasto */
    .km-with-sidebar .km-shell { left: auto; right: auto; transform: none; }
    .km-topbar-brand { display: none; }
    .km-topbar-title { display: none; }
    @media (min-width: 1024px) { .km-topbar-title { display: block; } }

    /* Menu ridotto a icone (classe km-rail su <html>, decisa dallo script sotto):
       automatico tra 1024 e 1279px, a scelta dell'utente sopra i 1280px.
       Passando col mouse si riapre sopra la pagina, senza spostarla. */
    @media (min-width: 1024px) {
        .km-rail .km-with-sidebar { padding-left: 76px; }
        .km-rail .km-side { width: 76px; overflow: hidden; }
        .km-rail .km-side:not(:hover) .km-side-brand, .km-rail.km-side-nohover .km-side .km-side-brand { justify-content: center; padding: 1.2rem 0 1rem; }
        .km-rail .km-side:not(:hover) .km-side-brand-text, .km-rail.km-side-nohover .km-side .km-side-brand-text,
        .km-rail .km-side:not(:hover) .km-side-link span, .km-rail.km-side-nohover .km-side .km-side-link span,
        .km-rail .km-side:not(:hover) .km-side-group-title, .km-rail.km-side-nohover .km-side .km-side-group-title,
        .km-rail .km-side:not(:hover) .km-side-me-text, .km-rail.km-side-nohover .km-side .km-side-me-text,
        .km-rail .km-side:not(:hover) .km-side-me-chev, .km-rail.km-side-nohover .km-side .km-side-me-chev,
        .km-rail .km-side:not(:hover) .km-side-toggle, .km-rail.km-side-nohover .km-side .km-side-toggle { display: none; }
        .km-rail .km-side:not(:hover) .km-side-acc, .km-rail.km-side-nohover .km-side .km-side-acc { padding: .6rem .6rem .9rem; }
        .km-rail .km-side:not(:hover) .km-side-me, .km-rail.km-side-nohover .km-side .km-side-me { justify-content: center; padding: .5rem 0; }
        .km-rail .km-side:not(:hover) .km-side-scroll, .km-rail.km-side-nohover .km-side .km-side-scroll { padding: .4rem .6rem 1rem; }
        .km-rail .km-side:not(:hover) .km-side-group, .km-rail.km-side-nohover .km-side .km-side-group { margin-top: .35rem; padding-top: .35rem; border-top: 1px solid rgba(255,255,255,.07); }
        .km-rail .km-side:not(:hover) .km-side-group-head, .km-rail.km-side-nohover .km-side .km-side-group-head { display: none; }
        .km-rail .km-side:not(:hover) .km-side-group-links, .km-rail.km-side-nohover .km-side .km-side-group-links { grid-template-rows: 1fr; }
        .km-rail .km-side:not(:hover) .km-side-link, .km-rail.km-side-nohover .km-side .km-side-link { justify-content: center; padding: .4rem 0; min-height: 36px; margin-bottom: 1px; }
        .km-rail .km-side:not(:hover) .km-side-brand, .km-rail.km-side-nohover .km-side .km-side-brand { padding: .9rem 0 .6rem; }
        .km-rail .km-side:not(:hover) .km-side-link.is-active::before, .km-rail.km-side-nohover .km-side .km-side-link.is-active::before { left: -.6rem; }
        .km-rail:not(.km-side-nohover) .km-side:hover { width: 248px; box-shadow: 12px 0 40px rgba(0,0,0,.45); transition-delay: .12s; }
    }
    .km-side-me-row { display: flex; align-items: center; gap: .4rem; }
    .km-side-toggle { display: none; align-items: center; justify-content: center; width: 34px; height: 34px; flex-shrink: 0;
        border: 1px solid rgba(255,255,255,.1); border-radius: 10px; background: rgba(255,255,255,.03); color: rgba(203,213,225,.75); cursor: pointer; transition: background .22s, color .22s; }
    .km-side-toggle:hover { background: rgba(255,255,255,.08); color: #fff; }
    .km-side-toggle svg { width: 16px; height: 16px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; transition: transform .22s; }
    @media (min-width: 1280px) { .km-side-toggle { display: flex; } }
    .km-side-collapsed .km-side-toggle svg { transform: rotate(180deg); }

    /* Tablet e telefono: cassetto */
    @media (max-width: 1023px) {
        .km-side { width: 280px; transform: translateX(-102%); box-shadow: none; }
        .km-side.is-open { transform: translateX(0); box-shadow: 0 20px 60px rgba(0,0,0,.45); }
        .km-with-sidebar { padding-left: 0; }
        .km-topbar-brand { display: flex; }
    }
    @media (min-width: 1024px) {
        .km-side-burger, .km-side-backdrop { display: none !important; }
    }
    @media (max-width: 1023px) {
        .km-side-mobile-only { display: block; }
    }
    @media (max-width: 639px) {
        /* sul telefono scorre tutto il cassetto, menu e account insieme */
        .km-side { overflow-y: auto; }
        .km-side-scroll { flex: none; overflow: visible; }
    }
</style>

<script>
    // Menu ridotto: preferenza salvata nel browser. Senza preferenza, si riduce da solo
    // nelle pagine con tabelle larghe (One-to-one, Messaggi).
    (function () {
        var html = document.documentElement;
        var wide = {{ request()->routeIs('one-to-ones.*', 'conversations.*') ? 'true' : 'false' }};
        window.kmSide = {
            pref: function () { try { return localStorage.getItem('km-side'); } catch (e) { return null; } },
            collapsed: function () { var p = this.pref(); return p ? p === 'collapsed' : wide; },
            apply: function () {
                var w = window.innerWidth, c = this.collapsed();
                html.classList.toggle('km-side-collapsed', c);
                html.classList.toggle('km-rail', w >= 1024 && (w < 1280 || c));
            },
            toggle: function () {
                try { localStorage.setItem('km-side', this.collapsed() ? 'open' : 'collapsed'); } catch (e) {}
                // Appena ridotto si chiude subito: niente apertura al passaggio
                // finché il mouse non esce dal menu e ci rientra.
                var side = document.querySelector('.km-side');
                if (this.collapsed() && side && side.matches(':hover')) {
                    html.classList.add('km-side-nohover');
                    side.addEventListener('mouseleave', function () { html.classList.remove('km-side-nohover'); }, { once: true });
                }
                this.apply();
            }
        };
        kmSide.apply();
        window.addEventListener('resize', function () { kmSide.apply(); });
        document.addEventListener('keydown', function (e) {
            var t = e.target, tag = (t && t.tagName) || '';
            if (e.key !== '[' || e.ctrlKey || e.metaKey || e.altKey || /INPUT|TEXTAREA|SELECT/.test(tag) || (t && t.isContentEditable)) return;
            if (window.innerWidth >= 1280) { e.preventDefault(); kmSide.toggle(); }
        });
    })();
</script>

<div class="km-side-backdrop" x-show="open" x-cloak x-transition.opacity @click="open = false"></div>

<aside class="km-side" :class="{ 'is-open': open }" aria-label="{{ __('nav.menu') }}" @keydown.escape.window="open = false">
    <a href="{{ route('dashboard') }}" class="km-side-brand">
        <span class="km-side-brand-mark"><img src="{{ asset('brand/kommunity-logo.png') }}" alt="Kommunity"></span>
        <span class="km-side-brand-text">
            <span class="km-side-brand-name" style="display:block;">Kommunity</span>
            <span class="km-side-brand-kicker" style="display:block;">{{ __('nav.tagline') }}</span>
        </span>
    </a>

    <div class="km-side-scroll">
        @foreach ($kmSideGroups as $groupLabel => $keys)
            @php $groupItems = array_filter(array_map(fn ($k) => isset($memberNavigationItems[$k]) ? [$k, $memberNavigationItems[$k]] : null, $keys)); @endphp
            @continue(empty($groupItems))
            @php
                $groupHasActive = collect($groupItems)->contains(fn ($gi) => request()->routeIs($gi[1]['active']));
                $groupId = $groupLabel ? \Illuminate\Support\Str::after($groupLabel, 'nav.group_') : null;
            @endphp
            <div class="{{ $groupLabel ? 'km-side-group' : '' }} {{ $groupHasActive ? 'has-active' : '' }}" @if ($groupId) data-km-group="{{ $groupId }}" @endif>
                @if ($groupLabel)
                    <button type="button" class="km-side-group-head" aria-expanded="true" onclick="kmSideGroups.toggle(this.parentElement)">
                        <span>{{ __($groupLabel) }}<span class="km-side-group-dot" aria-hidden="true"></span></span>
                        <svg class="km-side-group-chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                    </button>
                @endif
                <div class="km-side-group-links"><div>
                @foreach ($groupItems as [$key, $item])
                    @php $isActive = request()->routeIs($item['active']); @endphp
                    <a href="{{ route($item['route']) }}" class="km-side-link {{ $isActive ? 'is-active' : '' }}"
                       title="{{ __($item['label']) }}" @if ($isActive) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true">{!! $kmSideIcons[$key] ?? '<circle cx="12" cy="12" r="3"/>' !!}</svg>
                        <span>{{ __($item['label']) }}</span>
                    </a>
                @endforeach
                </div></div>
            </div>
        @endforeach
    </div>
    <script>
        // Sezioni a fisarmonica: stato ricordato nel browser (km-side-groups).
        // Senza preferenza: aperta solo la sezione della pagina in cui sei.
        // La sezione con la pagina attiva si riapre sempre.
        window.kmSideGroups = {
            load: function () { try { return JSON.parse(localStorage.getItem('km-side-groups') || '{}'); } catch (e) { return {}; } },
            save: function (s) { try { localStorage.setItem('km-side-groups', JSON.stringify(s)); } catch (e) {} },
            set: function (el, open) {
                el.classList.toggle('is-collapsed', ! open);
                var b = el.querySelector('.km-side-group-head'); if (b) b.setAttribute('aria-expanded', open ? 'true' : 'false');
            },
            toggle: function (el) {
                var open = el.classList.contains('is-collapsed'), s = this.load();
                s[el.dataset.kmGroup] = open; this.save(s); this.set(el, open);
            },
            init: function () {
                var s = this.load(), self = this;
                document.querySelectorAll('.km-side [data-km-group]').forEach(function (el) {
                    var id = el.dataset.kmGroup, active = el.classList.contains('has-active');
                    self.set(el, active || (id in s ? !! s[id] : false));
                });
            }
        };
        kmSideGroups.init();
    </script>


    {{-- Account: in fondo al menu. Clic sul nome → si aprono le voci. --}}
    @php
        $kmUser = Auth::user();
        $kmInitials = collect(preg_split('/\s+/', trim((string) $kmUser->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
        $kmAvatar = $kmUser->memberProfile?->displayImageUrl();
        $kmAccActive = request()->routeIs('profile.*');
    @endphp
    <div class="km-side-acc" x-data="{ acc: {{ $kmAccActive ? 'true' : 'false' }} }">
        <div x-show="acc" x-cloak x-transition.opacity class="km-side-acc-links">
            {{-- Solo telefono/tablet: Pianeta, lingua e notifiche (sul computer sono nella barra in alto) --}}
            <div class="km-side-mobile-only">
                @if (isset($userPlanets) && $userPlanets->count() > 1)
                    <div class="km-side-group-title" style="padding-top:.2rem;">{{ __('nav.change_planet') }}</div>
                    @foreach ($userPlanets as $planet)
                        <form method="POST" action="{{ route('planet.switch', $planet) }}">
                            @csrf
                            <button type="submit" class="km-side-link {{ $planet->id === $activePlanetId ? 'is-active' : '' }}">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/></svg>
                                <span>{{ $planet->name }}</span>
                            </button>
                        </form>
                    @endforeach
                @endif
                <a href="{{ route('notifications.index') }}" class="km-side-link">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
                    <span>{{ __('nav.notifications') }}@if ($navUnreadCount > 0) ({{ $navUnreadCount > 9 ? '9+' : $navUnreadCount }})@endif</span>
                </a>
                <div class="km-side-lang">
                    <a href="{{ route('locale.switch', 'it') }}" class="{{ app()->getLocale() === 'it' ? 'is-active' : '' }}">🇮🇹 IT</a>
                    <a href="{{ route('locale.switch', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'is-active' : '' }}">🇬🇧 EN</a>
                </div>
            </div>

            <a href="{{ route('profile.edit') }}" class="km-side-link {{ request()->routeIs('profile.edit') ? 'is-active' : '' }}" title="{{ __('nav.profile') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span>{{ __('nav.profile') }}</span>
            </a>
            <a href="{{ route('profile.notifications.edit') }}" class="km-side-link {{ request()->routeIs('profile.notifications.*') ? 'is-active' : '' }}" title="{{ __('nav.notifications_prefs') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/></svg>
                <span>{{ __('nav.notifications_prefs') }}</span>
            </a>
            <button type="button" class="km-side-link" title="{{ __('nav.change_password') }}" @click="$dispatch('km:open-password-modal'); open = false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span>{{ __('nav.change_password') }}</span>
            </button>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="km-side-link" title="{{ __('nav.logout') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                    <span>{{ __('nav.logout') }}</span>
                </button>
            </form>
        </div>

        <div class="km-side-me-row">
        <button type="button" class="km-side-me" @click="acc = ! acc" :aria-expanded="acc.toString()" title="{{ $kmUser->name }}">
            <span class="km-side-me-avatar">
                @if ($kmAvatar)
                    <img src="{{ $kmAvatar }}" alt="">
                @else
                    {{ $kmInitials }}
                @endif
            </span>
            <span class="km-side-me-text">
                <strong>{{ $kmUser->name }}</strong>
                <small>{{ __('nav.account') }}</small>
            </span>
            <svg class="km-side-me-chev" viewBox="0 0 24 24" aria-hidden="true" :style="acc ? 'transform:rotate(180deg)' : ''"><path d="M6 15l6-6 6 6"/></svg>
        </button>
        <button type="button" class="km-side-toggle" onclick="kmSide.toggle(); this.blur();" title="{{ __('nav.sidebar_toggle') }} ( [ )" aria-label="{{ __('nav.sidebar_toggle') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 17l-5-5 5-5"/><path d="M18 17l-5-5 5-5"/></svg>
        </button>
        </div>
    </div>
</aside>

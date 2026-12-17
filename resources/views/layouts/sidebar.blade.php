{{--
    Menu laterale (utenti loggati). Incluso da layouts/navigation dentro lo stesso x-data,
    quindi "open" apre/chiude il cassetto su mobile.
    Larghezze: ≥1280px completo · 1024–1279px solo icone · <1024px cassetto.
    Gli stili sono qui (non in kommunity.css) così vanno online con il solo "Update from Remote".
--}}
@php
    $kmSideGroups = [
        null            => ['dashboard'],
        'nav.group_network'       => ['directory', 'kmatch', 'one_to_one'],
        'nav.group_activity'      => ['events', 'referrals', 'forum'],
        'nav.group_communication' => ['messages', 'planet_chat'],
        'nav.group_account'       => ['faq', 'subscription'],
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
    .km-side-scroll { flex: 1; overflow-y: auto; padding: .4rem .75rem 1rem; scrollbar-width: thin; }
    .km-side-group { margin-top: 1rem; }
    .km-side-group-title { padding: 0 .75rem .4rem; font-size: .64rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: rgba(203,213,225,.45); white-space: nowrap; }
    .km-side-link { position: relative; display: flex; align-items: center; gap: .8rem; min-height: 42px; padding: .55rem .75rem; margin-bottom: 2px;
        border-radius: 12px; font-size: .92rem; font-weight: 500; color: #cbd5e1; text-decoration: none; white-space: nowrap;
        transition: background .22s cubic-bezier(.4,0,.2,1), color .22s cubic-bezier(.4,0,.2,1); }
    .km-side-link svg { width: 20px; height: 20px; flex-shrink: 0; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; opacity: .85; }
    .km-side-link:hover { background: rgba(255,255,255,.06); color: #fff; }
    .km-side-link.is-active { background: rgba(139,197,63,.15); color: #fff; font-weight: 600; }
    .km-side-link.is-active svg { color: #8bc53f; opacity: 1; }
    .km-side-link.is-active::before { content: ""; position: absolute; left: -.75rem; top: 9px; bottom: 9px; width: 3px; border-radius: 0 3px 3px 0; background: #8bc53f; }
    .km-side-account { display: none; border-top: 1px solid rgba(255,255,255,.08); padding: .9rem .75rem 1.2rem; }
    .km-side-account .km-side-user { padding: 0 .75rem .6rem; }
    .km-side-account .km-side-user strong { display: block; color: #f8fafc; font-size: .95rem; }
    .km-side-account .km-side-user span { font-size: .8rem; color: rgba(203,213,225,.6); word-break: break-all; }
    .km-side-account button.km-side-link { width: 100%; background: none; border: 0; cursor: pointer; font: inherit; text-align: left; }
    .km-side-account .km-side-danger { color: #fda4af; }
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
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-brand { justify-content: center; padding: 1.2rem 0 1rem; }
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-brand-text,
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-link span,
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-group-title { display: none; }
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-scroll { padding: .4rem .6rem 1rem; }
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-group { margin-top: .7rem; padding-top: .7rem; border-top: 1px solid rgba(255,255,255,.07); }
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-link { justify-content: center; padding: .55rem 0; }
        .km-rail .km-side:not(:hover):not(:focus-within) .km-side-link.is-active::before { left: -.6rem; }
        .km-rail .km-side:hover, .km-rail .km-side:focus-within { width: 248px; box-shadow: 12px 0 40px rgba(0,0,0,.45); transition-delay: .12s; }
    }
    .km-side-toggle { display: none; align-items: center; gap: .8rem; width: calc(100% - 1.5rem); margin: 0 .75rem 1rem; min-height: 40px; padding: .5rem .75rem;
        border: 1px solid rgba(255,255,255,.08); border-radius: 12px; background: rgba(255,255,255,.03); color: rgba(203,213,225,.75);
        font: inherit; font-size: .82rem; cursor: pointer; white-space: nowrap; transition: background .22s, color .22s; }
    .km-side-toggle:hover { background: rgba(255,255,255,.07); color: #fff; }
    .km-side-toggle svg { width: 18px; height: 18px; flex-shrink: 0; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; transition: transform .22s; }
    .km-side-toggle kbd { margin-left: auto; font: inherit; font-size: .7rem; padding: .05rem .4rem; border-radius: 6px; border: 1px solid rgba(255,255,255,.15); color: rgba(203,213,225,.6); }
    @media (min-width: 1280px) { .km-side-toggle { display: flex; } }
    .km-side-collapsed .km-side-toggle svg { transform: rotate(180deg); }
    .km-side-collapsed .km-side:not(:hover):not(:focus-within) .km-side-toggle { width: auto; margin: 0 .6rem 1rem; justify-content: center; padding: .5rem 0; }
    .km-side-collapsed .km-side:not(:hover):not(:focus-within) .km-side-toggle span,
    .km-side-collapsed .km-side:not(:hover):not(:focus-within) .km-side-toggle kbd { display: none; }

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
    @media (max-width: 639px) {
        .km-side-account { display: block; }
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
            <div class="{{ $groupLabel ? 'km-side-group' : '' }}">
                @if ($groupLabel)
                    <div class="km-side-group-title">{{ __($groupLabel) }}</div>
                @endif
                @foreach ($groupItems as [$key, $item])
                    @php $isActive = request()->routeIs($item['active']); @endphp
                    <a href="{{ route($item['route']) }}" class="km-side-link {{ $isActive ? 'is-active' : '' }}"
                       title="{{ __($item['label']) }}" @if ($isActive) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true">{!! $kmSideIcons[$key] ?? '<circle cx="12" cy="12" r="3"/>' !!}</svg>
                        <span>{{ __($item['label']) }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>

    <button type="button" class="km-side-toggle" onclick="kmSide.toggle(); this.blur();" title="{{ __('nav.sidebar_toggle') }} ( [ )">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 17l-5-5 5-5"/><path d="M18 17l-5-5 5-5"/></svg>
        <span>{{ __('nav.sidebar_toggle') }}</span>
        <kbd>[</kbd>
    </button>

    {{-- Telefono: account dentro il cassetto (in alto non c'è spazio per il menu utente) --}}
    <div class="km-side-account">
        <div class="km-side-user">
            <strong>{{ Auth::user()->name }}</strong>
            <span>{{ Auth::user()->email }}</span>
        </div>

        @if (isset($userPlanets) && $userPlanets->count() > 1)
            <div class="km-side-group-title" style="padding-top:.4rem;">{{ __('nav.change_planet') }}</div>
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
        <a href="{{ route('profile.edit') }}" class="km-side-link">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span>{{ __('nav.profile') }}</span>
        </a>
        <a href="{{ route('profile.notifications.edit') }}" class="km-side-link">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
            <span>{{ __('nav.notifications_prefs') }}</span>
        </a>
        <button type="button" class="km-side-link" @click="$dispatch('km:open-password-modal'); open = false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>{{ __('nav.change_password') }}</span>
        </button>
        <button type="button" class="km-side-link km-side-danger" @click="$dispatch('km:open-delete-modal'); open = false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
            <span>{{ __('nav.delete_account') }}</span>
        </button>

        <div class="km-side-lang">
            <a href="{{ route('locale.switch', 'it') }}" class="{{ app()->getLocale() === 'it' ? 'is-active' : '' }}">🇮🇹 IT</a>
            <a href="{{ route('locale.switch', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'is-active' : '' }}">🇬🇧 EN</a>
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="km-side-link">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                <span>{{ __('nav.logout') }}</span>
            </button>
        </form>
    </div>
</aside>

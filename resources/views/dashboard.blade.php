<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    {{--
        Dashboard 12/2026. Stili tutti qui (classi .kd-*) e non nel CSS compilato:
        così va online con il solo "Update from Remote".
    --}}
    @push('styles')
        <style>
            .kd { padding-top: 1.25rem; padding-bottom: 2.5rem; display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.1rem; }
            .kd-card { position: relative; border: 1px solid rgba(255,255,255,.08); border-radius: 22px; padding: 1.25rem 1.35rem;
                background: linear-gradient(160deg, rgba(255,255,255,.055), rgba(255,255,255,.02)); box-shadow: 0 14px 40px rgba(0,0,0,.25); }
            .kd-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: .9rem; }
            .kd-card-head h2 { margin: 0; font-size: 1.08rem; font-weight: 800; color: #f8fafc; letter-spacing: -.01em; }
            .kd-card-head p { margin: .15rem 0 0; font-size: .8rem; color: rgba(226,232,240,.5); }
            .kd-link { font-size: .78rem; font-weight: 700; color: #9ad84a; text-decoration: none; white-space: nowrap; }
            .kd-link:hover { text-decoration: underline; }

            /* Hero */
            .kd-hero { position: relative; overflow: hidden; border-radius: 26px; padding: 1.6rem 1.75rem 1.4rem; border: 1px solid rgba(139,197,63,.18);
                background: radial-gradient(circle at 92% -10%, rgba(139,197,63,.28), transparent 42%), radial-gradient(circle at 0% 120%, rgba(45,212,191,.14), transparent 40%),
                linear-gradient(135deg, #0d1f26, #08151c); box-shadow: 0 18px 60px rgba(0,0,0,.35); }
            .kd-hero::after { content: "K"; position: absolute; right: 1.5rem; top: -4.5rem; font-size: 15rem; font-weight: 900; line-height: 1; color: rgba(255,255,255,.03); transform: skewX(-8deg); pointer-events: none; }
            .kd-hero-top { position: relative; z-index: 1; display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 1rem; }
            .kd-eyebrow { font-size: .68rem; font-weight: 800; letter-spacing: .2em; text-transform: uppercase; color: #9ad84a; }
            .kd-hero h1 { margin: .35rem 0 0; font-size: clamp(1.5rem, 2.4vw, 2.1rem); font-weight: 900; letter-spacing: -.02em; color: #fff; line-height: 1.15; }
            .kd-hero h1 span { color: #8bc53f; }
            .kd-hero-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
            .kd-btn { display: inline-flex; align-items: center; gap: .4rem; padding: .62rem 1.1rem; border-radius: 999px; font-size: .85rem; font-weight: 800; text-decoration: none; border: 1px solid transparent; cursor: pointer; transition: transform .15s, background .2s; white-space: nowrap; }
            .kd-btn:hover { transform: translateY(-1px); }
            .kd-btn-primary { background: #8bc53f; color: #020b12; box-shadow: 0 8px 24px rgba(139,197,63,.25); }
            .kd-btn-ghost { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.14); color: #f1f5f9; }
            .kd-btn-sm { padding: .38rem .8rem; font-size: .76rem; }
            .kd-progress { margin-top: .9rem; display: flex; align-items: center; gap: .7rem; max-width: 420px; font-size: .75rem; color: rgba(226,232,240,.65); }
            .kd-progress-bar { flex: 1; height: 6px; border-radius: 999px; background: rgba(255,255,255,.08); overflow: hidden; }
            .kd-progress-bar span { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #8bc53f, #2dd4bf); }

            /* Stat */
            .kd-stats { position: relative; z-index: 1; margin-top: 1.25rem; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .7rem; }
            .kd-stat { display: flex; align-items: center; gap: .8rem; padding: .8rem .95rem; border-radius: 16px; background: rgba(2,11,18,.45); border: 1px solid rgba(255,255,255,.07); text-decoration: none; transition: border-color .2s, transform .15s; }
            .kd-stat:hover { border-color: rgba(139,197,63,.4); transform: translateY(-1px); }
            .kd-stat-icon { width: 38px; height: 38px; flex-shrink: 0; border-radius: 12px; display: flex; align-items: center; justify-content: center; }
            .kd-stat-icon svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
            .kd-stat strong { display: block; font-size: 1.35rem; font-weight: 900; color: #fff; line-height: 1; font-variant-numeric: tabular-nums; }
            .kd-stat small { display: block; margin-top: .2rem; font-size: .72rem; color: rgba(226,232,240,.55); }
            .kd-stat.is-hot { border-color: rgba(245,158,11,.45); background: rgba(245,158,11,.08); }
            .t-green { background: rgba(139,197,63,.15); color: #9ad84a; }
            .t-amber { background: rgba(245,158,11,.15); color: #fcd34d; }
            .t-teal  { background: rgba(45,212,191,.15); color: #5eead4; }
            .t-blue  { background: rgba(96,165,250,.15); color: #93c5fd; }

            /* Layout */
            .kd-grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 1.1rem; align-items: start; }
            .kd-col { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.1rem; min-width: 0; }

            /* Liste */
            .kd-list { display: grid; grid-template-columns: minmax(0, 1fr); gap: .55rem; }
            .kd-item { display: flex; align-items: center; gap: .85rem; padding: .75rem .85rem; border-radius: 16px; background: rgba(255,255,255,.035); border: 1px solid rgba(255,255,255,.06); text-decoration: none; color: inherit; transition: border-color .2s, background .2s; }
            a.kd-item:hover, .kd-item:hover { border-color: rgba(139,197,63,.3); background: rgba(255,255,255,.05); }
            .kd-item-body { flex: 1; min-width: 0; }
            .kd-item-title { margin: 0; font-size: .9rem; font-weight: 700; color: #f8fafc; line-height: 1.3; }
            .kd-item-sub { margin: .15rem 0 0; font-size: .76rem; color: rgba(226,232,240,.5); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .kd-item-actions { display: flex; align-items: center; gap: .4rem; flex-shrink: 0; }
            .kd-item-actions form { margin: 0; }
            .kd-ico { width: 40px; height: 40px; flex-shrink: 0; border-radius: 13px; display: flex; align-items: center; justify-content: center; font-size: 1.05rem; }
            .kd-ico svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
            .kd-avatar { width: 40px; height: 40px; flex-shrink: 0; border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center;
                background: rgba(139,197,63,.15); color: #9ad84a; font-weight: 800; font-size: .85rem; border: 1px solid rgba(139,197,63,.3); }
            .kd-avatar img { width: 100%; height: 100%; object-fit: cover; }
            .kd-date { width: 48px; flex-shrink: 0; text-align: center; padding: .35rem 0; border-radius: 13px; border: 1px solid rgba(255,255,255,.1); background: rgba(255,255,255,.03); }
            .kd-date small { display: block; font-size: .6rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: rgba(226,232,240,.55); }
            .kd-date strong { display: block; font-size: 1.15rem; font-weight: 900; color: #fff; line-height: 1.1; }
            .kd-date.is-today { border-color: rgba(139,197,63,.5); background: rgba(139,197,63,.12); }
            .kd-date.is-today small { color: #9ad84a; }
            .kd-tag { display: inline-flex; align-items: center; padding: .12rem .5rem; border-radius: 999px; font-size: .62rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; vertical-align: middle; }
            .kd-status { padding: .22rem .6rem; border-radius: 999px; font-size: .66rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; border: 1px solid; white-space: nowrap; }
            .kd-empty { padding: 1.3rem; border-radius: 16px; border: 1px dashed rgba(255,255,255,.12); text-align: center; font-size: .85rem; color: rgba(226,232,240,.6); }
            .kd-empty.is-ok { border-style: solid; border-color: rgba(139,197,63,.25); background: rgba(139,197,63,.06); color: #cfe8b0; }

            /* K-Meet */
            .kd-kmatch { background: radial-gradient(circle at 100% 0%, rgba(139,197,63,.25), transparent 55%), linear-gradient(160deg, rgba(255,255,255,.06), rgba(255,255,255,.02)); border-color: rgba(139,197,63,.25); }
            .kd-kmatch-person { display: flex; align-items: center; gap: .9rem; }
            .kd-kmatch-person .kd-avatar { width: 56px; height: 56px; font-size: 1.05rem; }
            .kd-ring { --p: 0; width: 58px; height: 58px; flex-shrink: 0; border-radius: 50%; display: flex; align-items: center; justify-content: center;
                background: conic-gradient(#8bc53f calc(var(--p) * 1%), rgba(255,255,255,.08) 0); }
            .kd-ring span { width: 46px; height: 46px; border-radius: 50%; background: #0a1a21; display: flex; align-items: center; justify-content: center; font-size: .85rem; font-weight: 900; color: #fff; }

            /* Una cosa da fare per volta */
            .kd-next { display: flex; align-items: center; gap: 1.1rem; border-color: rgba(139,197,63,.4); background: linear-gradient(135deg, rgba(139,197,63,.16), rgba(45,212,191,.06)); }
            .kd-next-ico { width: 54px; height: 54px; flex-shrink: 0; border-radius: 17px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; background: rgba(2,11,18,.45); }
            .kd-next-body { flex: 1; min-width: 0; overflow-wrap: anywhere; }
            .kd-next h2 { margin: .25rem 0 0; font-size: 1.2rem; font-weight: 800; line-height: 1.3; color: #f8fafc; }
            .kd-next p { margin: .25rem 0 0; font-size: .9rem; line-height: 1.5; color: rgba(226,232,240,.78); }

            /* Pianeta */
            .kd-chat { display: grid; gap: .45rem; margin: .2rem 0 .9rem; }
            .kd-chat-msg { font-size: .8rem; color: rgba(226,232,240,.78); line-height: 1.35; padding: .5rem .7rem; border-radius: 12px; background: rgba(255,255,255,.04); }
            .kd-chat-msg b { color: #9ad84a; font-weight: 700; }
            .kd-note { margin-top: .7rem; font-size: .7rem; color: rgba(148,163,184,.85); }

            /* Azioni rapide */
            .kd-quick { display: grid; grid-template-columns: 1fr 1fr; gap: .55rem; }
            .kd-quick a { display: flex; flex-direction: column; gap: .5rem; padding: .85rem; border-radius: 16px; background: rgba(255,255,255,.035); border: 1px solid rgba(255,255,255,.06);
                font-size: .8rem; font-weight: 700; color: #f1f5f9; text-decoration: none; transition: border-color .2s, transform .15s; }
            .kd-quick a:hover { border-color: rgba(139,197,63,.35); transform: translateY(-1px); }

            @media (max-width: 1279px) { .kd-grid { grid-template-columns: minmax(0, 1fr) 320px; } }
            @media (max-width: 1023px) { .kd-grid { grid-template-columns: minmax(0, 1fr); } .kd-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
            @media (max-width: 560px) {
                .kd-hero { padding: 1.2rem 1.1rem; border-radius: 22px; }
                .kd-card { padding: 1rem; border-radius: 18px; }
                .kd-item { flex-wrap: wrap; }
                .kd-next { flex-wrap: wrap; align-items: flex-start; gap: .9rem; }
                .kd-next-ico { width: 44px; height: 44px; font-size: 1.2rem; }
                .kd-next .kd-btn { width: 100%; justify-content: center; }
                .kd-item-actions { width: 100%; justify-content: flex-end; }
            }
        </style>
    @endpush

    @php
        $mp            = $user->memberProfile;
        $firstName     = \Illuminate\Support\Str::of($user->name)->before(' ');
        $completionPct = (int) ($profileCompletion['percentage'] ?? 0);
        $missingCount  = count($profileCompletion['missing'] ?? []);
        $hasOnepage    = (bool) optional($user->memberOnepage)->slug;

        $initials = function (?string $name): string {
            return collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)
                ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') ?: '?';
        };
        // Colore di stato unico in tutto il sito (giallo attesa, verde confermato, blu fatto, grigio chiuso)
        $statusStyle = fn (string $v) => (\App\Enums\OneToOneStatus::tryFrom($v) ?? \App\Enums\OneToOneStatus::Cancelled)->pillStyle();

        // Agenda: 1:1 confermati + eventi, in ordine di data
        $agenda = collect();
        foreach ($upcomingMeetings as $m) {
            $other = $m->requester_id === $user->id ? $m->recipient : $m->requester;
            $agenda->push(['type' => 'meeting', 'at' => $m->requested_at, 'model' => $m, 'other' => $other]);
        }
        foreach ($upcomingEvents as $e) {
            $agenda->push(['type' => 'event', 'at' => $e->starts_at, 'model' => $e, 'other' => null]);
        }
        $agenda = $agenda->filter(fn ($a) => $a['at'])->sortBy(fn ($a) => $a['at']->timestamp)->take(5)->values();

        $todoCount = $toAnswer->count() + ($completionPct < 100 ? 1 : 0) + (! empty($kmatchOpen) ? 1 : 0) + ($unreadMessages > 0 ? 1 : 0);
    @endphp

    <div class="km-shell-wide kd">

        @if ($needsOnboarding ?? false)
            <section class="kd-card" style="border-color:rgba(245,158,11,.35);">
                <div class="kd-card-head" style="margin:0;align-items:center;flex-wrap:wrap;">
                    <div>
                        <span class="kd-eyebrow" style="color:#fcd34d;">{{ __('profile_essentials.eyebrow') }}</span>
                        <h2 style="margin-top:.3rem;">{{ __('profile_essentials.banner_title') }}</h2>
                        <p>{{ __('profile_essentials.banner_text', ['fields' => \App\Services\ProfileEssentials::sentence($missingEssentials)]) }}</p>
                    </div>
                    <a href="{{ route('profile.essentials') }}" class="kd-btn kd-btn-primary">{{ __('profile_essentials.banner_cta') }}</a>
                </div>
            </section>
        @endif

        {{-- ── Hero ─────────────────────────────────────────────────────────── --}}
        <section class="kd-hero">
            <div class="kd-hero-top">
                <div style="min-width:0;">
                    <span class="kd-eyebrow">{{ ucfirst(now()->translatedFormat('l j F')) }}@if ($planet) · {{ $planet['name'] }}@endif</span>
                    <h1>{{ __('dashboard.hello', ['name' => $firstName]) }} <span>{{ __('dashboard.hello_sub') }}</span></h1>
                    @if ($completionPct < 100)
                        <div class="kd-progress">
                            <div class="kd-progress-bar"><span style="width: {{ $completionPct }}%"></span></div>
                            <span>{{ $completionPct }}% {{ mb_strtolower(__('dashboard.profile_pct')) }}</span>
                        </div>
                    @endif
                </div>
                <div class="kd-hero-actions">
                    <a href="{{ route('profile.edit') }}" class="kd-btn kd-btn-ghost">{{ $completionPct < 100 ? __('dashboard.complete_profile') : __('dashboard.edit_profile') }}</a>
                    @if ($hasOnepage)
                        <a href="{{ route('members.show', $user->memberOnepage->slug) }}" class="kd-btn kd-btn-primary">{{ __('dashboard.personal_page') }} ↗</a>
                    @else
                        <a href="{{ route('profile.edit') }}" class="kd-btn kd-btn-primary">{{ __('dashboard.create_page') }}</a>
                    @endif
                </div>
            </div>

            <div class="kd-stats">
                <a href="{{ route('profile.edit') }}" class="kd-stat">
                    <span class="kd-stat-icon t-green"><svg viewBox="0 0 24 24"><path d="M20 21a8 8 0 1 0-16 0"/><circle cx="12" cy="7" r="4"/></svg></span>
                    <span><strong>{{ $completionPct }}%</strong><small>{{ __('dashboard.stat_profile') }}</small></span>
                </a>
                <a href="{{ route('one-to-ones.index') }}" class="kd-stat {{ $toAnswer->isNotEmpty() ? 'is-hot' : '' }}">
                    <span class="kd-stat-icon t-amber"><svg viewBox="0 0 24 24"><path d="M17 3l4 4-4 4"/><path d="M21 7H9"/><path d="M7 21l-4-4 4-4"/><path d="M3 17h12"/></svg></span>
                    <span><strong>{{ $toAnswer->count() }}</strong><small>{{ __('dashboard.stat_to_answer') }}</small></span>
                </a>
                <a href="#kd-agenda" class="kd-stat">
                    <span class="kd-stat-icon t-teal"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
                    <span><strong>{{ $agenda->count() }}</strong><small>{{ __('dashboard.stat_agenda') }}</small></span>
                </a>
                <a href="{{ route('conversations.index') }}" class="kd-stat {{ $unreadMessages > 0 ? 'is-hot' : '' }}">
                    <span class="kd-stat-icon t-blue"><svg viewBox="0 0 24 24"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><path d="M22 6l-10 7L2 6"/></svg></span>
                    <span><strong>{{ $unreadMessages }}</strong><small>{{ __('dashboard.stat_unread') }}</small></span>
                </a>
            </div>
        </section>

        @if ($nextMove)
            <section class="kd-card kd-next" aria-label="{{ __('next_move.eyebrow') }}">
                <span class="kd-next-ico" aria-hidden="true">{{ $nextMove['icon'] }}</span>
                <div class="kd-next-body">
                    <span class="kd-eyebrow">{{ __('next_move.eyebrow') }}</span>
                    <h2>{{ $nextMove['title'] }}</h2>
                    <p>{{ $nextMove['text'] }}</p>
                </div>
                <a href="{{ $nextMove['url'] }}" class="kd-btn {{ str_starts_with($nextMove['key'], 'done') ? 'kd-btn-ghost' : 'kd-btn-primary' }}">{{ $nextMove['cta'] }}</a>
            </section>
        @elseif ($quickQuestions)
            <section class="kd-card kd-next">
                <span class="kd-next-ico" aria-hidden="true">⚡</span>
                <div class="kd-next-body">
                    <span class="kd-eyebrow">{{ __('quick_setup.eyebrow') }}</span>
                    <h2>{{ trans_choice('quick_setup.box_title', $quickQuestions, ['n' => $quickQuestions]) }}</h2>
                    <p>{{ __('quick_setup.box_text') }}</p>
                </div>
                <a href="{{ route('kmatch.quick-setup') }}" class="kd-btn kd-btn-primary">{{ __('quick_setup.box_cta') }}</a>
            </section>
        @endif

        @if ($waitingPlanet)
            <section class="kd-card" role="status" style="border-color:rgba(245,158,11,.45);background:rgba(245,158,11,.08);">
                <h2 style="margin:0;font-size:1.08rem;font-weight:800;color:#f8fafc;">⏳ {{ __('planet_admin.waiting_title', ['planet' => $waitingPlanet->chapter->name]) }}</h2>
                <p style="margin:.35rem 0 0;color:rgba(226,232,240,.8);line-height:1.55;">{{ __('planet_admin.waiting_text') }}</p>
                @if ($waitingPlanet->proposedChapter)
                    <div style="margin-top:.9rem;padding-top:.9rem;border-top:1px solid rgba(255,255,255,.12);">
                        <strong style="color:#f8fafc;">{{ __('planet_admin.notice_proposal_title', ['other' => $waitingPlanet->proposedChapter->name]) }}</strong>
                        <p style="margin:.3rem 0 .7rem;color:rgba(226,232,240,.8);line-height:1.55;">{{ __('planet_admin.proposal_question') }}</p>
                        <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
                            <form method="POST" action="{{ route('planet.proposal.answer', [$waitingPlanet, 'accetta']) }}">
                                @csrf
                                <button type="submit" style="border:0;border-radius:999px;padding:.6rem 1.1rem;font-weight:700;background:#8bc53f;color:#020b12;cursor:pointer;">{{ __('planet_admin.proposal_yes', ['planet' => $waitingPlanet->proposedChapter->name]) }}</button>
                            </form>
                            <form method="POST" action="{{ route('planet.proposal.answer', [$waitingPlanet, 'rifiuta']) }}">
                                @csrf
                                <button type="submit" style="border:1px solid rgba(255,255,255,.25);border-radius:999px;padding:.6rem 1.1rem;font-weight:700;background:transparent;color:#f8fafc;cursor:pointer;">{{ __('planet_admin.proposal_no') }}</button>
                            </form>
                        </div>
                    </div>
                @endif
            </section>
        @endif

        <div class="kd-grid">
            {{-- ── Colonna principale ─────────────────────────────────────── --}}
            <div class="kd-col">

                {{-- Da fare --}}
                <section class="kd-card">
                    <div class="kd-card-head">
                        <div>
                            <h2>{{ __('dashboard.todo_title') }} @if ($todoCount > 0)<span class="kd-tag t-amber" style="margin-left:.35rem;">{{ $todoCount }}</span>@endif</h2>
                            <p>{{ __('dashboard.todo_sub') }}</p>
                        </div>
                    </div>
                    <div class="kd-list">
                        @foreach ($toAnswer as $r)
                            @php
                                $who = $r->requester_id === $user->id ? $r->recipient : $r->requester;
                                $whoAvatar = $who?->memberProfile?->displayImageUrl();
                            @endphp
                            <div class="kd-item">
                                <span class="kd-avatar">@if ($whoAvatar)<img src="{{ $whoAvatar }}" alt="">@else{{ $initials($who?->name) }}@endif</span>
                                <div class="kd-item-body">
                                    <p class="kd-item-title">{{ __($r->status->value === 'rescheduled' ? 'dashboard.todo_rescheduled' : 'dashboard.todo_request', ['name' => $who?->name ?? '—']) }}</p>
                                    <p class="kd-item-sub">
                                        {{ $r->requested_at ? ucfirst($r->requested_at->translatedFormat('D j M, H:i')) : __('dashboard.date_tbd') }}
                                        · {{ $r->meeting_mode === 'online' ? __('dashboard.online') : __('dashboard.in_person') }}
                                        @if ($r->goal) · {{ \Illuminate\Support\Str::limit($r->goal, 70) }} @endif
                                    </p>
                                </div>
                                <div class="kd-item-actions">
                                    <form method="POST" action="{{ route('one-to-ones.status', $r) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="accepted">
                                        <button type="submit" class="kd-btn kd-btn-primary kd-btn-sm">{{ __('dashboard.accept') }}</button>
                                    </form>
                                    <a href="{{ route('one-to-ones.show', $r->id) }}" class="kd-btn kd-btn-ghost kd-btn-sm">{{ __('dashboard.open') }}</a>
                                </div>
                            </div>
                        @endforeach

                        @if (! empty($kmatchOpen))
                            <a href="{{ route('kmatch.show', $kmatchOpen) }}" class="kd-item">
                                <span class="kd-ico t-green">✨</span>
                                <div class="kd-item-body">
                                    <p class="kd-item-title">{{ __('dashboard.todo_kmatch', ['name' => $kmatchOpen->matchedUser?->name, 'score' => $kmatchOpen->score]) }}</p>
                                    <p class="kd-item-sub">{{ __('dashboard.todo_kmatch_sub') }}</p>
                                </div>
                                <span class="kd-btn kd-btn-ghost kd-btn-sm">{{ __('dashboard.open') }}</span>
                            </a>
                        @endif

                        @if ($unreadMessages > 0)
                            <a href="{{ route('conversations.index', ['filter' => 'unread']) }}" class="kd-item">
                                <span class="kd-ico t-blue"><svg viewBox="0 0 24 24"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><path d="M22 6l-10 7L2 6"/></svg></span>
                                <div class="kd-item-body">
                                    <p class="kd-item-title">{{ $unreadMessages === 1 ? __('dashboard.todo_unread_one') : __('dashboard.todo_unread', ['count' => $unreadMessages]) }}</p>
                                </div>
                                <span class="kd-btn kd-btn-ghost kd-btn-sm">{{ __('dashboard.reply') }}</span>
                            </a>
                        @endif

                        @if ($completionPct < 100)
                            <a href="{{ route('profile.edit') }}" class="kd-item">
                                <span class="kd-ico t-amber"><svg viewBox="0 0 24 24"><path d="M20 21a8 8 0 1 0-16 0"/><circle cx="12" cy="7" r="4"/></svg></span>
                                <div class="kd-item-body">
                                    <p class="kd-item-title">{{ __('dashboard.todo_profile', ['count' => $missingCount]) }}</p>
                                    <p class="kd-item-sub">{{ __('dashboard.todo_profile_sub') }}</p>
                                </div>
                                <span class="kd-btn kd-btn-ghost kd-btn-sm">{{ __('dashboard.open') }}</span>
                            </a>
                        @endif

                        @if ($todoCount === 0)
                            <div class="kd-empty is-ok">✓ {{ __('dashboard.todo_empty') }}</div>
                        @endif
                    </div>
                </section>

                {{-- Agenda --}}
                <section class="kd-card" id="kd-agenda">
                    <div class="kd-card-head">
                        <div>
                            <h2>{{ __('dashboard.agenda_title') }}</h2>
                            <p>{{ __('dashboard.agenda_sub') }}</p>
                        </div>
                        <a href="{{ route('events.index') }}" class="kd-link">{{ __('dashboard.see_all') }} →</a>
                    </div>
                    <div class="kd-list">
                        @forelse ($agenda as $a)
                            @php
                                $at = $a['at'];
                                $when = $at->isToday() ? __('dashboard.today') : ($at->isTomorrow() ? __('dashboard.tomorrow') : ucfirst($at->translatedFormat('l')));
                            @endphp
                            @if ($a['type'] === 'meeting')
                                @php $m = $a['model']; @endphp
                                <div class="kd-item">
                                    <span class="kd-date {{ $at->isToday() ? 'is-today' : '' }}"><small>{{ $at->translatedFormat('M') }}</small><strong>{{ $at->format('j') }}</strong></span>
                                    <div class="kd-item-body">
                                        <p class="kd-item-title">{{ __('dashboard.agenda_meeting', ['name' => $a['other']?->name ?? '—']) }}</p>
                                        <p class="kd-item-sub">{{ $when }} · {{ $at->format('H:i') }} · {{ $m->meeting_mode === 'online' ? __('dashboard.online') : ($m->meeting_location ?: __('dashboard.in_person')) }}</p>
                                    </div>
                                    <div class="kd-item-actions">
                                        @if ($m->meeting_mode === 'online' && $m->meeting_link && $at->isToday())
                                            <a href="{{ $m->meeting_link }}" target="_blank" rel="noopener" class="kd-btn kd-btn-primary kd-btn-sm">{{ __('dashboard.agenda_join') }}</a>
                                        @endif
                                        <a href="{{ route('one-to-ones.show', $m->id) }}" class="kd-btn kd-btn-ghost kd-btn-sm">{{ __('dashboard.open') }}</a>
                                    </div>
                                </div>
                            @else
                                @php $e = $a['model']; @endphp
                                <a href="{{ route('events.show', $e) }}" class="kd-item">
                                    <span class="kd-date {{ $at->isToday() ? 'is-today' : '' }}"><small>{{ $at->translatedFormat('M') }}</small><strong>{{ $at->format('j') }}</strong></span>
                                    <div class="kd-item-body">
                                        <p class="kd-item-title">{{ $e->title }} <span class="kd-tag t-teal" style="margin-left:.3rem;">{{ __('dashboard.agenda_event') }}</span></p>
                                        <p class="kd-item-sub">{{ $when }} · {{ $at->format('H:i') }}@if ($e->location) · {{ $e->location }}@endif</p>
                                    </div>
                                </a>
                            @endif
                        @empty
                            <div class="kd-empty">
                                {{ __('dashboard.agenda_empty') }}
                                <div style="margin-top:.7rem;"><a href="{{ route('directory.index') }}" class="kd-btn kd-btn-primary kd-btn-sm">{{ __('dashboard.agenda_empty_cta') }}</a></div>
                            </div>
                        @endforelse
                    </div>
                </section>

                {{-- Richieste ricevute --}}
                <section data-ability="one_to_one" class="kd-card">
                    <div class="kd-card-head">
                        <div><h2>{{ __('dashboard.recent_title') }}</h2></div>
                        <a href="{{ route('one-to-ones.index') }}" class="kd-link">{{ __('dashboard.recent_cta') }} →</a>
                    </div>
                    <div class="kd-list">
                        @forelse ($receivedOneToOnes->take(4) as $r)
                            @php $ra = $r->requester?->memberProfile?->displayImageUrl(); @endphp
                            <a href="{{ route('one-to-ones.show', $r->id) }}" class="kd-item">
                                <span class="kd-avatar">@if ($ra)<img src="{{ $ra }}" alt="">@else{{ $initials($r->requester?->name) }}@endif</span>
                                <div class="kd-item-body">
                                    <p class="kd-item-title">{{ $r->requester?->name ?? '—' }}</p>
                                    <p class="kd-item-sub">{{ $r->goal ?: '—' }}</p>
                                </div>
                                <div class="kd-item-actions">
                                    <span class="kd-item-sub" style="margin:0;">{{ optional($r->requested_at ?? $r->created_at)->format('d/m') }}</span>
                                    <span class="kd-status" style="{{ $statusStyle($r->status->value) }}">{{ $r->status->label() }}</span>
                                </div>
                            </a>
                        @empty
                            <div class="kd-empty">{{ __('dashboard.recent_empty') }}</div>
                        @endforelse
                    </div>
                </section>
            </div>

            {{-- ── Colonna laterale ───────────────────────────────────────── --}}
            <div class="kd-col">
                @if ($kmatchEnabled)
                    <section class="kd-card kd-kmatch">
                        <div class="kd-card-head">
                            <div><span class="kd-eyebrow">✨ K-Meet</span></div>
                            <a href="{{ route('kmatch.index') }}" class="kd-link">{{ __('dashboard.kmatch_all') }} →</a>
                        </div>
                        @if (! empty($kmatchOpen))
                            @php $ku = $kmatchOpen->matchedUser; $kav = $ku?->memberProfile?->displayImageUrl(); @endphp
                            <div class="kd-kmatch-person">
                                <span class="kd-avatar">@if ($kav)<img src="{{ $kav }}" alt="">@else{{ $initials($ku?->name) }}@endif</span>
                                <div style="flex:1;min-width:0;">
                                    <p class="kd-item-title" style="font-size:1rem;">{{ $ku?->name }}</p>
                                    <p class="kd-item-sub">{{ $ku?->memberProfile?->professions?->pluck('name')->join(', ') }}</p>
                                </div>
                                <span class="kd-ring" style="--p: {{ $kmatchOpen->score }};"><span>{{ $kmatchOpen->score }}%</span></span>
                            </div>
                            <a href="{{ route('kmatch.show', $kmatchOpen) }}" class="kd-btn kd-btn-primary" style="margin-top:1rem;width:100%;justify-content:center;">{{ __('kmatch.dash_cta') }}</a>
                        @else
                            <p style="margin:0;font-size:.85rem;color:rgba(226,232,240,.7);">{{ __('dashboard.kmatch_next') }}</p>
                            <a href="{{ route('profile.notifications.edit') }}" class="kd-link" style="display:inline-block;margin-top:.7rem;">{{ __('dashboard.kmatch_prefs') }} →</a>
                        @endif
                        @if (\App\Services\Features::enabled('kmatch_value'))
                            @php $kmValue = app(\App\Services\KMatch\KMatchValue::class)->forUser(auth()->id()); @endphp
                            <p class="kd-note" style="margin-top:.9rem;">💶 {{ $kmValue['count'] > 0
                                ? __('kmatch_extra.value_dashboard', ['value' => number_format($kmValue['value'], 0, ',', '.'), 'count' => $kmValue['count']])
                                : __('kmatch_extra.value_dashboard_none') }}</p>
                        @endif
                    </section>
                @endif

                <section class="kd-card">
                    <div class="kd-card-head">
                        <div>
                            <h2>🪐 {{ $planet['name'] ?? __('dashboard.planet_title') }}</h2>
                            @if ($planet)
                                <p>{{ __('dashboard.planet_members', ['count' => $planet['members']]) }}@if ($planet['unread'] > 0) · <span style="color:#9ad84a;font-weight:700;">{{ __('dashboard.planet_unread', ['count' => min($planet['unread'], 99)]) }}</span>@endif</p>
                            @endif
                        </div>
                    </div>
                    @if ($planet && \App\Services\PlanetStars::enabled() && ($kmStar = app(\App\Services\PlanetStars::class)->latestForChapter((int) $planet['id'])))
                        <p class="kd-note" style="margin:0 0 .8rem;">⭐ {{ __('kmatch_extra.star_dashboard', ['name' => __('kmatch_extra.star_name'), 'month' => $kmStar->monthLabel(), 'user' => $kmStar->user?->name]) }}</p>
                        @if ((int) $kmStar->user_id === auth()->id())
                            <div style="margin:-.4rem 0 .8rem;">@include('share._linkedin', ['shareType' => 'star', 'shareId' => $kmStar->id])</div>
                        @endif
                    @endif
                    @if ($planet)
                        <div data-ability="planet_chat" class="kd-chat">
                            @forelse ($planet['messages'] as $msg)
                                <div class="kd-chat-msg"><b>{{ \Illuminate\Support\Str::of($msg->user?->name)->before(' ') }}</b> {{ \Illuminate\Support\Str::limit($msg->body, 90) }}</div>
                            @empty
                                <div class="kd-empty" style="padding:.9rem;">{{ __('dashboard.planet_empty') }}</div>
                            @endforelse
                        </div>
                        <a href="{{ route('planet.chat.show', $planet['id']) }}" class="kd-btn kd-btn-ghost" style="width:100%;justify-content:center;">{{ __('dashboard.planet_open') }}</a>
                        <p data-ability="planet_chat" class="kd-note">⏳ {{ __('planet_chat.retention_notice', ['days' => \App\Console\Commands\PrunePlanetChat::DEFAULT_DAYS]) }}</p>
                    @else
                        <div class="kd-empty">{{ __('dashboard.planet_none') }}</div>
                    @endif
                </section>

                <section class="kd-card">
                    <div class="kd-card-head"><div><h2>{{ __('dashboard.quick_title') }}</h2></div></div>
                    <div class="kd-quick">
                        <a href="{{ route('one-to-ones.index', ['compose' => 1]) }}"><span class="kd-ico t-green"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v8M8 12h8"/></svg></span>{{ __('dashboard.quick_1to1') }}</a>
                        <a href="{{ route('conversations.index') }}"><span class="kd-ico t-teal"><svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>{{ __('dashboard.quick_message') }}</a>
                        <a href="{{ route('referrals.index') }}"><span class="kd-ico t-amber"><svg viewBox="0 0 24 24"><path d="m22 2-7 20-4-9-9-4 20-7zM22 2 11 13"/></svg></span>{{ __('dashboard.quick_referral') }}</a>
                        <a href="{{ route('directory.index') }}"><span class="kd-ico t-blue"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg></span>{{ __('dashboard.quick_members') }}</a>
                    </div>
                </section>

                <section data-ability="referrals" class="kd-card">
                    <div class="kd-card-head">
                        <div><h2>{{ __('dashboard.referrals_title') }}</h2></div>
                        <a href="{{ route('referrals.index') }}" class="kd-link">{{ __('dashboard.see_all') }} →</a>
                    </div>
                    <div class="kd-list">
                        @forelse ($sentReferrals->take(3) as $referral)
                            @php
                                $rs = $referral->status?->value;
                                $rsStyle = match ($rs) {
                                    'won' => 'color:#9ad84a;border-color:rgba(139,197,63,.35);background:rgba(139,197,63,.1);',
                                    'lost' => 'color:#fda4af;border-color:rgba(244,63,94,.35);background:rgba(244,63,94,.1);',
                                    'pending' => 'color:#fcd34d;border-color:rgba(245,158,11,.35);background:rgba(245,158,11,.1);',
                                    default => 'color:#94a3b8;border-color:rgba(148,163,184,.3);background:rgba(148,163,184,.08);',
                                };
                            @endphp
                            <div class="kd-item" style="padding:.6rem .75rem;">
                                <div class="kd-item-body">
                                    <p class="kd-item-title" style="font-size:.84rem;">{{ $referral->title ?: '—' }}</p>
                                    @if ($referral->recipient?->name)<p class="kd-item-sub">{{ __('dashboard.referrals_to', ['name' => $referral->recipient->name]) }}</p>@endif
                                </div>
                                <span class="kd-status" style="{{ $rsStyle }}">{{ $referral->status?->label() ?? '—' }}</span>
                            </div>
                        @empty
                            <div class="kd-empty" style="padding:1rem;">
                                {{ __('dashboard.referrals_empty') }}
                                <a href="{{ route('referrals.index') }}" class="kd-link" style="margin-left:.3rem;">{{ __('dashboard.referrals_cta') }}</a>
                            </div>
                        @endforelse
                    </div>
                </section>
            </div>
        </div>

        @php
            $hasMeaningfulAnalytics = ! empty($analytics) && (
                ($analytics['one_to_ones']['completed'] ?? 0) > 0 ||
                ($analytics['referrals']['won'] ?? 0) > 0 ||
                ($analytics['referrals']['won_value'] ?? 0) > 0
            );
        @endphp
        @if ($hasMeaningfulAnalytics)
            @include('partials.dashboard-analytics', ['analytics' => $analytics])
        @endif
    </div>

    @include('onboarding._wizard')
</x-app-layout>

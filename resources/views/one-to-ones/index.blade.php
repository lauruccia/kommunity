{{-- Agenda 1:1 a schede: Da fare · In programma · Archivio. Ogni riga apre la pagina del singolo 1:1. --}}
<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('one-to-ones._styles')

    <style>
        .ka-layout { display: grid; grid-template-columns: minmax(0, 1fr) 21rem; gap: 1.1rem; align-items: start; }
        .ka-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 1rem; margin-bottom: 1.1rem; }
        .ka-hero h1 { margin: 0; font-size: clamp(1.6rem, 3.4vw, 2.2rem); font-weight: 900; letter-spacing: -.03em; color: #fff; }
        .ka-hero-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
        .ka-tabs { display: flex; gap: .4rem; flex-wrap: wrap; margin-bottom: .9rem; }
        .ka-tab { display: inline-flex; align-items: center; gap: .5rem; padding: .55rem 1rem; border-radius: 999px; border: 1px solid rgba(255,255,255,.12);
                  background: rgba(255,255,255,.04); color: rgba(248,250,252,.78); font-weight: 800; font-size: .9rem; text-decoration: none; transition: border-color .15s, background .15s; }
        .ka-tab:hover { border-color: rgba(139,197,63,.4); color: #fff; }
        .ka-tab.is-active { background: rgba(139,197,63,.16); border-color: rgba(139,197,63,.55); color: #fff; }
        .ka-count { min-width: 1.5rem; padding: .05rem .45rem; border-radius: 999px; background: rgba(255,255,255,.1); font-size: .76rem; text-align: center; }
        .ka-count.is-hot { background: #fcd34d; color: #1f1300; }
        .ka-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; margin-bottom: .8rem; }
        .ka-filters summary { list-style: none; cursor: pointer; }
        .ka-filters summary::-webkit-details-marker { display: none; }
        .ka-filter-form { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .6rem; margin-top: .7rem; padding: .9rem; border-radius: 16px;
                          border: 1px solid rgba(255,255,255,.1); background: rgba(2,11,18,.6); align-items: end; }
        .ka-filter-form label span { display: block; margin-bottom: .3rem; font-size: .68rem; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: rgba(248,250,252,.5); }
        .ka-list { display: grid; gap: .6rem; }
        .ka-row { display: grid; grid-template-columns: auto minmax(0, 1.3fr) minmax(0, 1fr) auto; gap: .9rem; align-items: center; padding: .85rem 1rem;
                  border-radius: 18px; border: 1px solid rgba(255,255,255,.09); background: rgba(255,255,255,.035); transition: border-color .15s, background .15s; }
        .ka-row:hover { border-color: rgba(139,197,63,.35); background: rgba(255,255,255,.055); }
        .ka-row.is-todo { border-left: 3px solid #fcd34d; }
        .ka-who { min-width: 0; }
        .ka-name { display: block; font-weight: 800; color: #fff; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ka-name:hover { text-decoration: underline; }
        .ka-sub { font-size: .78rem; color: rgba(248,250,252,.55); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ka-goal { font-size: .84rem; color: rgba(248,250,252,.7); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .ka-when { font-size: .82rem; font-weight: 700; color: #fff; }
        .ka-side { display: flex; flex-direction: column; align-items: flex-end; gap: .4rem; }
        .ka-status { display: inline-flex; align-items: center; gap: .35rem; padding: .22rem .65rem; border-radius: 999px; border: 1px solid; font-size: .72rem; font-weight: 800; white-space: nowrap; }
        .ka-status::before { content: ""; width: .42rem; height: .42rem; border-radius: 999px; background: currentColor; }
        .ka-hint { font-size: .72rem; font-weight: 800; color: #fcd34d; text-transform: uppercase; letter-spacing: .08em; }
        .ka-empty { padding: 2.2rem 1rem; text-align: center; border: 1px dashed rgba(255,255,255,.14); border-radius: 18px; color: rgba(248,250,252,.62); }
        .ka-slot { display: flex; justify-content: space-between; gap: .6rem; padding: .7rem .85rem; border-radius: 14px; border: 1px solid rgba(255,255,255,.08); background: rgba(255,255,255,.035); }
        .ka-input { width: 100%; padding: .6rem .8rem; border-radius: 12px; border: 1px solid rgba(255,255,255,.14); background: rgba(2,11,18,.55); color: #f8fafc; font: inherit; font-size: .88rem; }
        .ka-input:focus { outline: none; border-color: #8bc53f; }
        .ka-pager { margin-top: .9rem; }
        .km-dark-modal { background: linear-gradient(135deg, #031822, #052532); border: 1px solid rgba(255,255,255,.12); box-shadow: 0 30px 80px rgba(0,0,0,.65); }
        @media (max-width: 1100px) { .ka-layout { grid-template-columns: 1fr; } }
        @media (max-width: 760px) {
            .ka-row { grid-template-columns: auto minmax(0, 1fr); }
            .ka-row .ka-goal-col { grid-column: 1 / -1; }
            .ka-row .ka-side { grid-column: 1 / -1; flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: space-between; }
            .ka-filter-form { grid-template-columns: 1fr 1fr; }
        }
    </style>

    @php
        $me = (int) auth()->id();
        $planetName = auth()->user()->memberProfile?->chapter?->name ?? 'Kommunity';
        $tabUrl = fn (string $t) => route('one-to-ones.index', array_merge(collect($filters)->except(['compose', 'request'])->filter()->all(), ['tab' => $t]));
    @endphp

    <main class="km-shell-wide ko-page" style="padding-top:1.2rem;">
        <div class="ka-hero">
            <div>
                <p class="ko-eyebrow">{{ __('oto.agenda_eyebrow', ['planet' => $planetName]) }}</p>
                <h1>{{ __('oto.agenda_title') }}</h1>
            </div>
            <div class="ka-hero-actions">
                @if (\App\Services\OneToOne\OneToOneCommitments::enabled())
                    @php
                        $stepsToAnswer = app(\App\Services\OneToOne\OneToOneCommitments::class)->toAnswer((int) auth()->id());
                    @endphp
                    <a href="{{ route('one-to-ones.commitments') }}" class="ko-btn">{{ __('oto.steps_page_title') }} @if ($stepsToAnswer)<span class="ka-count is-hot">{{ $stepsToAnswer }}</span>@endif</a>
                @endif
                <a href="{{ route('directory.index') }}" class="ko-btn">{{ __('oto.find_people') }}</a>
                <button type="button" id="open-one-to-one-create-modal" class="ko-btn ko-btn-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    {{ __('oto.agenda_new_cta') }}
                </button>
            </div>
        </div>

        @foreach ($guestMeetings as $gift)
            <div class="ko-note ko-note-green" style="margin-bottom:.8rem;">
                🎁 {{ __('gift_meeting.agenda_line', ['guest' => $gift->guest_name, 'name' => $gift->user?->name, 'when' => $gift->meeting_at->translatedFormat('l j F, H:i')]) }}
                <a href="{{ route('gift-meetings.index') }}" class="ko-link">{{ __('gift_meeting.agenda_open') }} →</a>
            </div>
        @endforeach

        <div class="ka-layout">
            <section style="min-width:0;">
                <nav class="ka-tabs" aria-label="{{ __('oto.agenda_title') }}">
                    @foreach (['todo', 'upcoming', 'archive'] as $t)
                        <a href="{{ $tabUrl($t) }}" class="ka-tab {{ $tab === $t ? 'is-active' : '' }}" @if ($tab === $t) aria-current="page" @endif>
                            {{ __('oto.tab_' . $t) }}
                            <span class="ka-count {{ $t === 'todo' && $counts['todo'] > 0 ? 'is-hot' : '' }}">{{ $counts[$t] }}</span>
                        </a>
                    @endforeach
                </nav>

                <div class="ka-toolbar">
                    @if ($selectedMember)
                        <span class="ko-small ko-muted">{{ __('oto.filtered_with', ['name' => $selectedMember->name]) }}
                            <a href="{{ route('one-to-ones.index', ['tab' => $tab]) }}" class="ko-link">{{ __('oto.filter_remove') }}</a></span>
                    @else
                        <span class="ko-small ko-muted">@if ($requests->total()) {{ __('oto.shown_of', ['from' => $requests->firstItem(), 'to' => $requests->lastItem(), 'total' => $requests->total()]) }} @endif</span>
                    @endif
                    <details class="ka-filters" style="width:100%;max-width:100%;" @if ($hasFilters) open @endif>
                        <summary class="ko-btn ko-btn-sm" style="float:right;margin-top:-2.1rem;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                            {{ __('oto.filters') }}
                        </summary>
                        <form method="GET" class="ka-filter-form">
                            <input type="hidden" name="tab" value="{{ $tab }}">
                            <label><span>{{ __('oto.filter_search') }}</span>
                                <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="ka-input" placeholder="{{ __('oto.filter_search_ph') }}"></label>
                            <label><span>{{ __('oto.filter_member') }}</span>
                                <select name="member" class="ka-input">
                                    <option value="">{{ __('oto.filter_all') }}</option>
                                    @foreach ($members as $member)
                                        <option value="{{ $member->id }}" @selected((string) ($filters['member'] ?? '') === (string) $member->id)>{{ $member->name }}</option>
                                    @endforeach
                                </select></label>
                            <label><span>{{ __('oto.filter_status') }}</span>
                                <select name="status" class="ka-input">
                                    <option value="">{{ __('oto.filter_all') }}</option>
                                    @foreach ($statusOptions as $value => $label)
                                        <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select></label>
                            <div style="display:flex;gap:.4rem;">
                                <button type="submit" class="ko-btn ko-btn-primary ko-btn-sm" style="flex:1;">{{ __('oto.filter_apply') }}</button>
                                <a href="{{ route('one-to-ones.index', ['tab' => $tab]) }}" class="ko-btn ko-btn-sm">{{ __('oto.filter_reset') }}</a>
                            </div>
                        </form>
                    </details>
                </div>

                <div class="ka-list">
                    @forelse ($requests as $item)
                        @php
                            $isRequester = (int) $item->requester_id === $me;
                            $other = $isRequester ? $item->recipient : $item->requester;
                            $op = $other?->memberProfile;
                            $otherName = $other?->name ?? __('oto.deleted_user');
                            $otherAvatar = $op?->displayImageUrl();
                            $otherJob = $op?->profession?->name ?? $op?->profession_other ?? $op?->company_name;
                            $isTodo = in_array((int) $item->id, $todoIds, true);
                            $canRespond = $item->canRespondTo($me);
                            $url = route('one-to-ones.show', $item);
                            if ($isTodo && $canRespond) {
                                $hint = $item->status === \App\Enums\OneToOneStatus::Rescheduled ? __('oto.todo_new_time') : __('oto.todo_respond');
                                [$actLabel, $actUrl] = [__('oto.act_respond'), $url];
                            } elseif ($isTodo) {
                                $hint = __('oto.todo_feedback');
                                [$actLabel, $actUrl] = [__('oto.act_feedback'), $url . '#feedback'];
                            } else {
                                $hint = null;
                                [$actLabel, $actUrl] = [__('oto.act_open'), $url];
                            }
                            if (! $isTodo && $tab === 'upcoming') {
                                $hint = in_array($item->status, [\App\Enums\OneToOneStatus::Pending, \App\Enums\OneToOneStatus::Rescheduled], true) ? __('oto.todo_waiting') : null;
                            }
                            $isSoon = $item->status === \App\Enums\OneToOneStatus::Accepted && $item->meeting_mode === 'online' && $item->meeting_link
                                && $item->requested_at && now()->between($item->requested_at->copy()->subMinutes(15), $item->requested_at->copy()->addHour());
                        @endphp
                        <article class="ka-row {{ $isTodo ? 'is-todo' : '' }}">
                            @if ($otherAvatar)
                                <img src="{{ $otherAvatar }}" alt="" class="ko-avatar ko-avatar-sm">
                            @else
                                <span class="ko-avatar ko-avatar-sm">{{ \Illuminate\Support\Str::of($otherName)->substr(0, 1)->upper() }}</span>
                            @endif
                            <div class="ka-who">
                                <a href="{{ $url }}" class="ka-name">{{ $otherName }}</a>
                                <div class="ka-sub">{{ collect([$otherJob, $isRequester ? __('oto.dir_sent') : __('oto.dir_received')])->filter()->join(' · ') }}</div>
                                <div class="ka-when" style="margin-top:.2rem;">
                                    {{ $item->requested_at ? ucfirst($item->requested_at->translatedFormat('D j M, H:i')) : __('oto.date_tbd') }}
                                    <span class="ko-muted" style="font-weight:600;">· {{ $item->meeting_mode === 'online' ? __('oto.mode_online') : __('oto.mode_in_person') }}</span>
                                </div>
                            </div>
                            <div class="ka-goal-col"><p class="ka-goal" style="margin:0;">{{ $item->goal ?: __('oto.goal_none') }}</p></div>
                            <div class="ka-side">
                                <span class="ka-status" style="{{ $item->status->pillStyle() }}">{{ $item->status->label() }}</span>
                                @if ($hint)<span class="ka-hint" @if (! $isTodo) style="color:rgba(248,250,252,.5);" @endif>{{ $hint }}</span>@endif
                                @if ($isSoon)
                                    <a href="{{ $item->meeting_link }}" target="_blank" rel="noopener" class="ko-btn ko-btn-primary ko-btn-sm">{{ __('oto.act_join') }}</a>
                                @else
                                    <a href="{{ $actUrl }}" class="ko-btn ko-btn-sm {{ $isTodo ? 'ko-btn-primary' : '' }}">{{ $actLabel }}</a>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="ka-empty">
                            <p style="margin:0 0 .8rem;">{{ __('oto.tab_' . $tab . '_empty') }}</p>
                            @if ($tab !== 'archive')
                                <a href="{{ route('directory.index') }}" class="ko-btn ko-btn-sm">{{ __('oto.find_people') }}</a>
                            @endif
                        </div>
                    @endforelse
                </div>

                @if ($requests->hasPages())
                    <div class="ka-pager">{{ $requests->links() }}</div>
                @endif
            </section>

            <aside style="display:grid;gap:1rem;">
                <section class="ko-card">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.6rem;">
                        <div>
                            <p class="ko-eyebrow">{{ __('oto.slots_eyebrow') }}</p>
                            <h2 style="margin:0;">{{ __('oto.my_slots_title') }}</h2>
                        </div>
                        <span class="ka-count">{{ $availabilitySlots->count() }}</span>
                    </div>
                    <p class="ko-small ko-muted" style="margin:.5rem 0 .8rem;">{{ __('oto.slots_intro') }}</p>
                    <div style="display:grid;gap:.45rem;">
                        @forelse ($availabilitySlots as $slot)
                            <div class="ka-slot">
                                <div>
                                    <div style="font-weight:800;">{{ $weekdayOptions[$slot->weekday] ?? '' }} · {{ substr($slot->starts_at, 0, 5) }}–{{ substr($slot->ends_at, 0, 5) }}</div>
                                    <div class="ko-small ko-muted">{{ $slot->meeting_mode === 'online' ? __('oto.mode_online') : __('oto.mode_in_person') }}{{ $slot->location ? ' · ' . $slot->location : '' }}</div>
                                </div>
                                <form method="POST" action="{{ route('one-to-ones.availability.destroy', $slot) }}" style="margin:0;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" style="background:none;border:0;color:#fca5a5;font-weight:700;font-size:.8rem;cursor:pointer;">{{ __('oto.slot_delete') }}</button>
                                </form>
                            </div>
                        @empty
                            <div class="ka-empty" style="padding:1rem;">{{ __('oto.slots_none') }}</div>
                        @endforelse
                    </div>
                </section>

                <section class="ko-card">
                    <p class="ko-eyebrow">{{ __('oto.slot_new') }}</p>
                    <form method="POST" action="{{ route('one-to-ones.availability.store') }}" style="display:grid;gap:.55rem;margin-top:.4rem;">
                        @csrf
                        <select name="weekday" class="ka-input" required>
                            <option value="">{{ __('oto.slot_weekday') }}</option>
                            @foreach ($weekdayOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div>
                            <input type="time" name="starts_at" class="ka-input" required>
                            <p class="ko-small ko-muted" style="margin:.3rem 0 0;font-size:.74rem;">{{ __('oto.slot_hint') }}</p>
                        </div>
                        <select name="meeting_mode" class="ka-input">
                            <option value="online">{{ __('oto.mode_online') }}</option>
                            <option value="in_person">{{ __('oto.mode_in_person') }}</option>
                        </select>
                        <input type="text" name="location" class="ka-input" placeholder="{{ __('oto.slot_location_ph') }}">
                        <button type="submit" class="ko-btn">{{ __('oto.slot_add') }}</button>
                    </form>
                </section>
            </aside>
        </div>
    </main>

    {{-- NUOVO 1:1: si sceglie la persona, poi si apre il pannello unico "Prenota con …" --}}
    <div id="one-to-one-create-modal" style="display:none;position:fixed;inset:0;z-index:50;overflow-y:auto;background:rgba(2,11,18,.8);backdrop-filter:blur(4px);padding:1.5rem;">
        <div style="margin:4rem auto 0;width:100%;max-width:34rem;">
            <div class="km-dark-modal" style="display:flex;flex-direction:column;max-height:calc(100vh - 8rem);width:100%;overflow:hidden;border-radius:1.5rem;">
                <div style="display:flex;flex-shrink:0;align-items:center;justify-content:space-between;gap:1rem;padding:1rem 1.25rem;border-bottom:1px solid var(--km-line-dark);">
                    <h2 style="font-size:1.1rem;font-weight:800;color:var(--km-text);margin:0;">{{ __('oto.agenda_new_title') }}</h2>
                    <button type="button" data-close-one-to-one-modal class="km-button-secondary">{{ __('oto.agenda_close') }}</button>
                </div>
                <div style="padding:1.1rem 1.25rem;display:flex;flex-direction:column;min-height:0;">
                    <input id="one-to-one-member-query" type="text" class="km-dark-input" placeholder="{{ __('oto.agenda_search_ph') }}" autocomplete="off">
                    <p id="one-to-one-member-idle" class="km-muted" style="margin-top:.6rem;font-size:.78rem;">{{ __('oto.agenda_search_hint') }}</p>
                    <p id="one-to-one-member-empty" class="km-muted" style="display:none;margin-top:.6rem;font-size:.8rem;">{{ __('oto.agenda_none') }}</p>
                    <div id="one-to-one-member-results" style="margin-top:.7rem;overflow-y:auto;display:flex;flex-direction:column;gap:.4rem;"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const modal = document.getElementById('one-to-one-create-modal');
            const openButton = document.getElementById('open-one-to-one-create-modal');
            const queryInput = document.getElementById('one-to-one-member-query');
            const results = document.getElementById('one-to-one-member-results');
            const empty = document.getElementById('one-to-one-member-empty');
            const idle = document.getElementById('one-to-one-member-idle');
            const searchUrl = @json(route('members.search'));
            const noCompany = @json(__('oto.agenda_company_none'));
            if (!modal || !openButton) return;

            const esc = (v) => String(v ?? '').replace(/[&<>"'`]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;','`':'&#96;'}[c]));
            let timer = null;

            const search = () => {
                const q = queryInput.value.trim();
                clearTimeout(timer);
                if (q.length < 2) { results.innerHTML = ''; empty.style.display = 'none'; idle.style.display = ''; return; }
                timer = setTimeout(async () => {
                    let data = [];
                    try {
                        const resp = await fetch(`${searchUrl}?q=${encodeURIComponent(q)}`, { headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'} });
                        if (resp.ok) data = await resp.json();
                    } catch (e) { data = []; }
                    idle.style.display = 'none';
                    empty.style.display = data.length ? 'none' : '';
                    results.innerHTML = data.map((m) => `
                        <a href="${esc(m.url)}" style="display:block;padding:.65rem .9rem;border-radius:1rem;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.04);text-decoration:none;">
                            <div style="font-weight:700;font-size:.88rem;color:var(--km-text);">${esc(m.name)}</div>
                            <div style="font-size:.75rem;color:var(--km-text-muted);">${m.company ? esc(m.company) : esc(noCompany)}${m.city ? ' · ' + esc(m.city) : ''}</div>
                        </a>`).join('');
                }, 300);
            };

            const openModal = () => { modal.style.display = 'block'; queryInput.focus(); search(); };
            const closeModal = () => { modal.style.display = 'none'; };
            openButton.addEventListener('click', openModal);
            document.querySelectorAll('[data-close-one-to-one-modal]').forEach((b) => b.addEventListener('click', closeModal));
            modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modal.style.display !== 'none') closeModal(); });
            queryInput.addEventListener('input', search);
            @if ((int) request('compose'))
                openModal();
            @endif
        })();
    </script>
</x-app-layout>

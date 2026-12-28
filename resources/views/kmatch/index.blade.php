<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch.index_title') }}</h1>
            <p>{{ __('kmatch.index_intro') }}</p>
            @if ($enabled)
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin:.6rem 0;">
                    <a href="{{ route('kmatch.discover') }}" class="km-cta-primary">{{ __('kmatch_discover.cta') }}</a>
                    @if (\App\Services\KMatch\KMatchTables::enabled())
                        <a href="{{ route('kmatch.tables') }}" class="km-cta-secondary">{{ __('kmatch_extra.tables_title') }}</a>
                    @endif
                    <a href="{{ route('kmatch.introductions') }}" class="km-cta-secondary">
                        {{ __('kmatch_intro.title') }}
                        @if ($introsToDo > 0)
                            <span style="display:inline-grid;place-items:center;min-width:1.3rem;height:1.3rem;border-radius:999px;background:#f59e0b;color:#1c1917;font-size:.75rem;font-weight:700;margin-left:.35rem;">{{ $introsToDo }}</span>
                        @endif
                    </a>
                    @if (\App\Services\Features::enabled(\App\Services\KMatch\MemberNetwork::FLAG))
                        <a href="{{ route('kmatch.network') }}" class="km-cta-secondary">{{ __('kmatch_network.title') }}</a>
                    @endif
                    @if (\App\Services\KMatch\ReturnFavor::enabled())
                        <a href="{{ route('kmatch.favors') }}" class="km-cta-secondary">{{ __('kmatch_favor.title') }}</a>
                    @endif
                    @if (\App\Services\KMatch\GiftMeetings::enabled())
                        <a href="{{ route('gift-meetings.index') }}" class="km-cta-secondary">{{ __('gift_meeting.title') }}</a>
                    @endif
                    @if (\App\Services\KMatch\KMatchHelp::enabled())
                        <a href="{{ route('kmatch.help') }}" class="km-cta-secondary">
                            {{ __('kmatch_help.title') }}
                            @if ($helpToDo > 0)
                                <span style="display:inline-grid;place-items:center;min-width:1.3rem;height:1.3rem;border-radius:999px;background:#f59e0b;color:#1c1917;font-size:.75rem;font-weight:700;margin-left:.35rem;">{{ $helpToDo }}</span>
                            @endif
                        </a>
                    @endif
                    @if (\App\Services\Features::enabled(\App\Services\KMatch\KMatchScorer::INTRO_FLAG))
                        <a href="{{ route('kmatch.can-introduce') }}" class="km-cta-secondary">{{ __('kmatch_network.intro_title') }}</a>
                    @endif
                </div>
            @endif
            <p class="km-page-links">
                <a href="{{ route('kmatch.guide') }}">{{ __('kmatch_guide.link') }}</a>
                · <a href="{{ route('kmatch.guide') }}#ai">✨ {{ __('kmatch_guide.ai_link') }}</a>
                · <a href="{{ route('profile.notifications.edit') }}">{{ __('kmatch.prefs_link') }}</a>
            </p>
        </div>

        @if ($enabled && $profile && \App\Services\Features::enabled('kmatch_pause_box'))
            @include('kmatch._pause_box')
        @endif
        @if ($enabled && \App\Services\KMatch\MemberNetwork::bridgeChoiceOn() && ($profile?->match_bridge ?? true))
            {{-- Avviso da chiudere una volta: chi non vuole fare da ponte lo toglie dalle preferenze --}}
            <div class="km-dark-card km-box" id="km-bridge-note" hidden style="margin-bottom:1.2rem;display:flex;flex-wrap:wrap;gap:.7rem;align-items:center;justify-content:space-between;">
                <p style="margin:0;flex:1 1 260px;">{{ __('kmatch_network.bridge_note') }} <a href="{{ route('profile.notifications.edit') }}#presentazioni" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_network.bridge_change') }}</a></p>
                <button type="button" class="km-cta-secondary">{{ __('kmatch_network.bridge_ok') }}</button>
            </div>
            <script>
                (() => {
                    const note = document.getElementById('km-bridge-note'), key = 'km-bridge-note';
                    let seen = null;
                    try { seen = localStorage.getItem(key); } catch (e) {}
                    note.style.display = seen ? 'none' : 'flex';
                    note.hidden = !!seen;
                    note.querySelector('button').addEventListener('click', () => {
                        note.style.display = 'none';
                        try { localStorage.setItem(key, '1'); } catch (e) {}
                    });
                })();
            </script>
        @endif

        @if ($quickQuestions)
            <section class="km-dark-card km-box" style="margin-bottom:1.2rem;border:1px solid rgba(139,197,63,.45);display:flex;flex-wrap:wrap;gap:.8rem 1.2rem;align-items:center;justify-content:space-between;">
                <div style="flex:1 1 260px;min-width:0;">
                    <h2>⚡ {{ trans_choice('quick_setup.box_title', $quickQuestions, ['n' => $quickQuestions]) }}</h2>
                    <p style="margin:0;">{{ __('quick_setup.box_text') }}</p>
                </div>
                <a href="{{ route('kmatch.quick-setup') }}" class="km-cta-primary">{{ __('quick_setup.box_cta') }}</a>
            </section>
        @endif

        @if (\App\Services\KMatch\NeedFinder::enabled())
            @include('kmatch._need_form', ['need' => ''])
        @endif

        @if ($enabled && $goalOn && $profile)
            @php
                $goalActive = $profile->match_goal_set_at && $profile->match_goal_set_at->gte(now()->subDays(\App\Services\KMatch\KMatchService::GOAL_DAYS));
                $skipping = $profile->match_paused_until && $profile->match_paused_until->gte(today());
            @endphp
            <section class="km-dark-card km-box" style="margin-bottom:1.2rem;border:1px solid rgba(139,197,63,.35);">
                <h2>🎯 {{ __('kmatch_extra.goal_title') }}</h2>
                <p class="km-muted" style="margin-top:0;">{{ __('kmatch_extra.goal_help') }}</p>
                @if ($skipping)
                    <p class="km-help">{{ __('kmatch_extra.goal_skipping', ['date' => $profile->match_paused_until->translatedFormat('j F')]) }}</p>
                @endif
                <form method="POST" action="{{ route('kmatch.goal') }}" style="display:grid;gap:.6rem;">
                    @csrf
                    <div style="display:grid;gap:.6rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));">
                        <div class="km-form-row" style="margin:0;">
                            <label for="km-goal-text">{{ __('kmatch_extra.goal_text') }}</label>
                            <input id="km-goal-text" type="text" name="goal" maxlength="200" class="km-dark-input" value="{{ $goalActive ? $profile->match_goal : '' }}" placeholder="{{ __('kmatch_extra.goal_placeholder') }}">
                        </div>
                        <div class="km-form-row" style="margin:0;">
                            <label for="km-goal-prof">{{ __('kmatch_extra.goal_profession') }}</label>
                            <select id="km-goal-prof" name="profession_id" class="km-dark-input">
                                <option value="">—</option>
                                @foreach ($professions as $prof)
                                    <option value="{{ $prof->id }}" @selected($goalActive && (int) $profile->match_goal_profession_id === $prof->id)>{{ $prof->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
                        <button type="submit" name="action" value="save" class="km-cta-primary">{{ __('kmatch_extra.goal_save') }}</button>
                        @if ($goalActive)
                            <button type="submit" name="action" value="clear" class="km-cta-secondary">{{ __('kmatch_extra.goal_clear') }}</button>
                        @endif
                        @unless ($skipping)
                            <button type="submit" name="action" value="skip" class="km-cta-secondary">{{ __('kmatch_extra.goal_skip') }}</button>
                        @endunless
                    </div>
                    @if ($goalActive)
                        <p class="km-help" style="margin:0;">{{ __('kmatch_extra.goal_active_until', ['date' => $profile->match_goal_set_at->copy()->addDays(\App\Services\KMatch\KMatchService::GOAL_DAYS)->translatedFormat('j F')]) }}</p>
                    @endif
                </form>
            </section>
        @endif

        @if ($open->isEmpty() && $past->isEmpty())
            <div class="km-dark-panel km-empty">
                <div class="km-empty-icon">✨</div>
                <h2>{{ $enabled ? __('kmatch.empty_title') : __('kmatch.disabled') }}</h2>
                <p>{{ __('kmatch.empty_body') }}</p>
                <a href="{{ route('kmatch.guide') }}" class="km-cta-primary">{{ __('kmatch.empty_cta') }}</a>
            </div>
        @endif

        @if ($open->isNotEmpty())
            <p class="km-section-title">{{ __('kmatch.open_section') }}</p>
            <div style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,280px),1fr));">
                @foreach ($open as $m)
                    @continue(! $m->matchedUser)
                    @php
                        $mReasons = collect($m->reasons ?? [])
                            ->map(fn ($r) => __('kmatch.reason_' . ($r['key'] ?? ''), array_merge(['name' => explode(' ', trim($m->matchedUser->name))[0]], (array) ($r['params'] ?? []))))
                            ->reject(fn ($t) => str_starts_with($t, 'kmatch.'))->take(1)->all();
                    @endphp
                    {{-- Scheda persona unica --}}
                    <x-person-card :user="$m->matchedUser" :card="$cards[$m->matched_user_id] ?? []" :score="$m->score" :min-score="0"
                                   :reasons="$mReasons" source="kmatch" :ref="$m->id" :href="route('kmatch.show', $m)">
                        <x-slot:badges>
                            <span class="pc-chip" style="border-color:rgba(139,197,63,.45);color:#b5e27a;">{{ $m->displayStatusLabel() }}</span>
                            @if ($m->source === 'concierge')<span class="pc-chip">{{ __('kmatch.concierge_badge') }}</span>@endif
                            @if ($doorsN = $doors[$m->matched_user_id] ?? 0)<span class="pc-chip">{{ trans_choice('kmatch_network.doors_chip', $doorsN, ['n' => $doorsN]) }}</span>@endif
                            @if ($m->expires_at)<span class="pc-chip">{{ __('kmatch.expires_in', ['days' => max(0, (int) now()->diffInDays($m->expires_at, false))]) }}</span>@endif
                        </x-slot:badges>
                        <x-slot:actions>
                            <a href="{{ route('kmatch.show', $m) }}" class="pc-btn pc-btn-primary">{{ __('person_card.open_match') }}</a>
                            @if ($m->one_to_one_request_id)
                                <a href="{{ route('one-to-ones.show', $m->one_to_one_request_id) }}" class="pc-btn pc-btn-ghost">{{ __('person_card.open_oto') }}</a>
                            @else
                                <a href="{{ route('one-to-ones.book', ['user' => $m->matched_user_id, 'da' => 'kmatch', 'ref' => $m->id]) }}" class="pc-btn pc-btn-ghost">{{ __('person_card.book') }}</a>
                            @endif
                        </x-slot:actions>
                    </x-person-card>
                @endforeach
            </div>
        @endif

        @if ($past->isNotEmpty())
            <p class="km-section-title">{{ __('kmatch.past_section') }}</p>
            <div class="km-match-grid">
                @foreach ($past as $m)
                    <a href="{{ route('kmatch.show', $m) }}" class="km-dark-card km-match-card" style="opacity:.85;">
                        @include('kmatch._avatar', ['user' => $m->matchedUser])
                        <div class="km-match-meta">
                            <div class="km-match-name">{{ $m->matchedUser?->name }}</div>
                            <div class="km-match-sub">{{ $m->created_at->format('d/m/Y') }}</div>
                            <div style="margin-top:.45rem;"><span class="km-badge">{{ $m->displayStatusLabel() }}</span></div>
                        </div>
                        <div class="km-score-ring" style="--p: {{ $m->score }};"><span>{{ $m->score }}%</span></div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>

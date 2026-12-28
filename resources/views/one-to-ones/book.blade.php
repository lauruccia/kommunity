{{-- "Prenota con …": il pannello unico per fissare un 1:1, aperto da ogni punto del sito --}}
<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('one-to-ones._styles')
    @php
        $p = $host->memberProfile;
        $first = $ctx['first'];
        $profession = $p?->profession?->name ?? $p?->profession_other;
        $profileUrl = $host->memberOnepage?->slug ? route('members.show', $host->memberOnepage->slug) : null;
        $avatar = $p?->displayImageUrl();
        $hasFree = $freeCount > 0;
        $fmtDay = fn ($d) => ucfirst($d->translatedFormat('D j M'));
    @endphp

    <div class="km-shell ko-page">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('one-to-ones.index') }}" class="ko-back">← {{ __('oto.back') }}</a>

        <div class="ko-hero">
            @if ($avatar)
                <img src="{{ $avatar }}" alt="" class="ko-avatar">
            @else
                <span class="ko-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($host->name, 0, 1)) }}</span>
            @endif
            <div style="flex:1;min-width:220px;">
                <p class="ko-eyebrow">{{ __('oto.eyebrow') }}</p>
                <h1>{{ __('oto.book_title', ['name' => $host->name]) }}</h1>
                <p class="ko-sub">
                    @php $hostMeta = collect([$profession, $p?->company_name, $p?->city?->name])->filter()->join(' · '); @endphp
                    {{ $hostMeta }}
                    @if ($profileUrl){{ $hostMeta ? ' · ' : '' }}<a href="{{ $profileUrl }}" class="ko-link">{{ __('oto.view_profile') }}</a> @endif
                </p>
                <div class="ko-chips">
                    @if ($ctx['label'])
                        <span class="ko-chip ko-chip-green">{{ $ctx['label'] }}</span>
                    @endif
                    @if ($lastMet)
                        <span class="ko-chip">{{ __('oto.last_met', ['date' => $lastMet->requested_at?->translatedFormat('j F Y') ?? $lastMet->created_at->translatedFormat('j F Y')]) }}</span>
                    @endif
                </div>
            </div>
        </div>

        @if ($upcoming)
            <div class="ko-note ko-note-green ko-flash">
                {{ __('oto.upcoming_notice', ['date' => $upcoming->requested_at->translatedFormat('l j F, H:i')]) }}
                <a href="{{ route('one-to-ones.show', $upcoming) }}" class="ko-link">{{ __('oto.open') }} →</a>
            </div>
        @elseif ($pending)
            <div class="ko-note ko-note-amber ko-flash">
                {{ __('oto.pending_notice', ['name' => $first]) }}
                <a href="{{ route('one-to-ones.show', $pending) }}" class="ko-link">{{ __('oto.open') }} →</a>
            </div>
        @endif

        <div class="ko-layout">
            <div class="ko-stack">
                {{-- 1. Calendario: date vere, prenotazione immediata --}}
                <form method="POST" action="{{ route('one-to-ones.store') }}" class="ko-card" id="ko-book-form">
                    @csrf
                    <input type="hidden" name="recipient_id" value="{{ $host->id }}">
                    <input type="hidden" name="redirect_to" value="show">
                    <h2>{{ __('oto.slots_title') }}</h2>

                    @if (! $hasSlots)
                        <div class="ko-note">
                            <strong>{{ __('oto.no_slots_title', ['name' => $first]) }}</strong><br>
                            {{ __('oto.no_slots_text', ['name' => $first]) }}
                        </div>
                    @else
                        <p class="ko-help">{{ $hasFree ? __('oto.pick_hint') : __('oto.all_taken') }}</p>
                        <div class="ko-legend">
                            <span><i style="background:rgba(139,197,63,.35);border:1px solid #8bc53f;"></i>{{ __('oto.legend_free') }}</span>
                            <span><i style="background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.15);"></i><s>{{ __('oto.legend_taken') }}</s></span>
                        </div>

                        @foreach ($weeks as $weekStart => $items)
                            <div class="ko-week">
                                <p class="ko-week-title">{{ __('oto.week_of', ['date' => \Illuminate\Support\Carbon::parse($weekStart)->translatedFormat('j F')]) }}</p>
                                <div class="ko-pills" role="radiogroup">
                                    @foreach ($items as $o)
                                        @php $modeLabel = $o['mode'] === 'online' ? __('oto.mode_online') : __('oto.mode_in_person'); @endphp
                                        @if ($o['taken'])
                                            <div class="ko-pill is-taken" title="{{ $o['reason'] === 'me' ? __('oto.taken_me') : __('oto.taken_host') }}">
                                                <span>
                                                    <strong>{{ $fmtDay($o['at']) }}, {{ $o['at']->format('H:i') }}</strong>
                                                    <em>{{ $o['reason'] === 'me' ? __('oto.taken_me') : __('oto.taken_host') }}</em>
                                                </span>
                                            </div>
                                        @else
                                            <label class="ko-pill">
                                                <input type="radio" name="slot_pick" value="{{ $o['value'] }}" data-mode="{{ $o['mode'] }}"
                                                       data-location="{{ $o['location'] }}"
                                                       data-label="{{ ucfirst($o['at']->translatedFormat('l j F')) }}, {{ $o['at']->format('H:i') }} · {{ $modeLabel }}"
                                                       @checked(old('slot_pick') === $o['value'])>
                                                <span>
                                                    <strong>{{ $fmtDay($o['at']) }}, {{ $o['at']->format('H:i') }}</strong>
                                                    <em>{{ $modeLabel }}@if ($o['mode'] === 'in_person' && $o['location']) · {{ \Illuminate\Support\Str::limit($o['location'], 22) }}@endif</em>
                                                </span>
                                            </label>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    @endif

                    @if ($hasFree)
                        <hr class="ko-sep">
                        <div id="ko-chosen" class="ko-note ko-note-green" style="display:none;margin-bottom:.9rem;">
                            <span class="ko-label">{{ __('oto.selected') }}:</span> <strong id="ko-chosen-label"></strong>
                        </div>
                        <div class="ko-field">
                            <label for="ko-goal">{{ __('oto.goal_label') }}</label>
                            <textarea id="ko-goal" name="goal" rows="2" maxlength="1000" required class="ko-input">{{ old('goal', $ctx['goal']) }}</textarea>
                            <p class="ko-help">{{ __('oto.goal_help', ['name' => $first]) }}</p>
                        </div>
                        <div class="ko-field" id="ko-location-row" style="display:none;">
                            <label for="ko-location">{{ __('oto.location_label') }}</label>
                            <input id="ko-location" type="text" name="meeting_location" maxlength="255" class="ko-input" placeholder="{{ __('oto.location_ph') }}" value="{{ old('meeting_location') }}">
                        </div>
                        <details class="ko-details" style="margin-bottom:1rem;">
                            <summary>{{ __('oto.notes_label', ['name' => $first]) }}</summary>
                            <div>
                                <div class="ko-field">
                                    <textarea name="pre_notes" rows="2" maxlength="2000" class="ko-input" placeholder="{{ __('oto.notes_ph') }}">{{ old('pre_notes') }}</textarea>
                                </div>
                                <div class="ko-field" id="ko-link-row">
                                    <label for="ko-link">{{ __('oto.link_label') }}</label>
                                    <input id="ko-link" type="url" name="meeting_link" maxlength="500" class="ko-input" placeholder="{{ __('oto.link_ph') }}" value="{{ old('meeting_link') }}">
                                    <p class="ko-help">{{ __('oto.link_help') }}</p>
                                </div>
                            </div>
                        </details>
                        <div class="ko-actions">
                            <button type="submit" class="ko-btn ko-btn-primary ko-btn-lg" id="ko-book-submit" @disabled(! old('slot_pick'))>{{ __('oto.submit_book') }}</button>
                            <span class="ko-help" id="ko-book-hint">{{ __('oto.submit_book_hint') }}</span>
                        </div>
                    @endif
                </form>

                {{-- 2. "Nessun orario va bene? Proponi tu" --}}
                <form method="POST" action="{{ route('one-to-ones.store') }}" class="ko-card">
                    @csrf
                    <input type="hidden" name="recipient_id" value="{{ $host->id }}">
                    <input type="hidden" name="redirect_to" value="show">
                    <details class="ko-details" @if (! $hasFree || old('requested_at')) open @endif>
                        <summary>{{ __('oto.propose_title') }}</summary>
                        <div>
                            <p class="ko-help" style="margin-bottom:.9rem;">{{ __('oto.propose_help', ['name' => $first]) }}</p>
                            <div class="ko-grid-2">
                                <div class="ko-field">
                                    <label for="ko-when">{{ __('oto.propose_when') }}</label>
                                    <input id="ko-when" type="datetime-local" name="requested_at" required class="ko-input"
                                           min="{{ now()->addHour()->format('Y-m-d\TH:i') }}" value="{{ old('requested_at') }}">
                                </div>
                                <div class="ko-field">
                                    <label for="ko-mode">{{ __('oto.propose_mode') }}</label>
                                    <select id="ko-mode" name="meeting_mode" class="ko-input">
                                        <option value="online" @selected(old('meeting_mode', 'online') === 'online')>{{ __('oto.mode_online') }}</option>
                                        <option value="in_person" @selected(old('meeting_mode') === 'in_person')>{{ __('oto.mode_in_person') }}</option>
                                    </select>
                                </div>
                            </div>
                            <div class="ko-field">
                                <label for="ko-goal-2">{{ __('oto.goal_label') }}</label>
                                <textarea id="ko-goal-2" name="goal" rows="2" maxlength="1000" required class="ko-input">{{ old('goal', $ctx['goal']) }}</textarea>
                            </div>
                            <div class="ko-field">
                                <label for="ko-notes-2">{{ __('oto.notes_label', ['name' => $first]) }}</label>
                                <textarea id="ko-notes-2" name="pre_notes" rows="2" maxlength="2000" class="ko-input" placeholder="{{ __('oto.notes_ph') }}">{{ old('pre_notes') }}</textarea>
                            </div>
                            <button type="submit" class="ko-btn">{{ __('oto.submit_propose') }}</button>
                        </div>
                    </details>
                </form>
            </div>

            {{-- Colonna laterale: con chi --}}
            <aside class="ko-card">
                <h3>{{ __('oto.person_title') }}</h3>
                <div style="display:flex;align-items:center;gap:.75rem;">
                    @if ($avatar)
                        <img src="{{ $avatar }}" alt="" class="ko-avatar ko-avatar-sm">
                    @else
                        <span class="ko-avatar ko-avatar-sm" aria-hidden="true">{{ mb_strtoupper(mb_substr($host->name, 0, 1)) }}</span>
                    @endif
                    <div>
                        <strong>{{ $host->name }}</strong>
                        <div class="ko-small ko-muted">{{ collect([$profession, $p?->city?->name])->filter()->join(' · ') }}</div>
                    </div>
                </div>
                @if ($bio = ($p?->short_bio ?: $p?->bio))
                    <p class="ko-text ko-small" style="margin-top:.8rem;">{{ \Illuminate\Support\Str::limit(strip_tags((string) $bio), 260) }}</p>
                @endif
                <div class="ko-actions" style="margin-top:1rem;">
                    @if ($profileUrl)
                        <a href="{{ $profileUrl }}" class="ko-btn ko-btn-sm">{{ __('oto.view_profile') }}</a>
                    @endif
                    <a href="{{ route('conversations.index', ['to' => $host->id]) }}" class="ko-btn ko-btn-sm">{{ __('oto.message') }}</a>
                </div>
            </aside>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            var form = document.getElementById('ko-book-form');
            if (!form) return;
            var submit = document.getElementById('ko-book-submit');
            var hint = document.getElementById('ko-book-hint');
            var chosen = document.getElementById('ko-chosen');
            var chosenLabel = document.getElementById('ko-chosen-label');
            var locRow = document.getElementById('ko-location-row');
            var loc = document.getElementById('ko-location');
            var linkRow = document.getElementById('ko-link-row');
            function update() {
                var r = form.querySelector('input[name="slot_pick"]:checked');
                if (!submit) return;
                submit.disabled = !r;
                if (hint) hint.style.display = r ? 'none' : '';
                if (!r) return;
                if (chosen) { chosen.style.display = ''; chosenLabel.textContent = r.dataset.label; }
                var inPerson = r.dataset.mode === 'in_person';
                if (locRow) locRow.style.display = inPerson ? '' : 'none';
                if (linkRow) linkRow.style.display = inPerson ? 'none' : '';
                if (inPerson && loc && !loc.value && r.dataset.location) loc.value = r.dataset.location;
            }
            form.querySelectorAll('input[name="slot_pick"]').forEach(function (r) { r.addEventListener('change', update); });
            update();
        })();
    </script>
    @endpush
</x-app-layout>

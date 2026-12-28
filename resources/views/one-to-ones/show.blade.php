{{-- Pagina del singolo 1:1: le 5 tappe, una sola azione principale, il resto in secondo piano --}}
<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('one-to-ones._styles')
    @php
        $p = $other?->memberProfile;
        $avatar = $p?->displayImageUrl();
        $profession = $p?->profession?->name ?? $p?->profession_other;
        $profileUrl = $other?->memberOnepage?->slug ? route('members.show', $other->memberOnepage->slug) : null;
        $next = $journey['next'];
        $when = $oto->requested_at ? ucfirst($oto->requested_at->translatedFormat('l j F Y, H:i')) : __('oto.date_tbd');
        $modeLabel = $oto->meeting_mode === 'online' ? __('oto.mode_online') : __('oto.mode_in_person');
        $isRescheduled = $oto->status === \App\Enums\OneToOneStatus::Rescheduled;
        $canReschedule = ! in_array($oto->status, [\App\Enums\OneToOneStatus::Completed, \App\Enums\OneToOneStatus::Cancelled, \App\Enums\OneToOneStatus::Declined, \App\Enums\OneToOneStatus::Expired], true)
            && ! $oto->completionStarted();
        $statusVars = $oto->status->pillStyle();
        $bookAgainUrl = $other ? route('one-to-ones.book', ['user' => $other->id, 'da' => 'agenda']) : null;
        $referralUrl = route('referrals.index', ['da_1to1' => $oto->id]) . '#nuova-referenza';
    @endphp

    <div class="km-shell ko-page">
        <a href="{{ route('one-to-ones.index') }}" class="ko-back">← {{ __('oto.back_agenda') }}</a>

        {{-- Testata --}}
        <div class="ko-hero">
            @if ($avatar)
                <img src="{{ $avatar }}" alt="" class="ko-avatar">
            @else
                <span class="ko-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $other?->name, 0, 1)) }}</span>
            @endif
            <div style="flex:1;min-width:220px;">
                <p class="ko-eyebrow">{{ __('oto.eyebrow') }}</p>
                <h1>{{ __('oto.show_title', ['name' => $other?->name ?? '—']) }}</h1>
                <p class="ko-sub">{{ $when }} · {{ $modeLabel }}</p>
                <div class="ko-chips">
                    <span class="ko-chip" style="{{ $statusVars }}">{{ $oto->status->label() }}</span>
                    <span class="ko-chip">{{ $isRequester ? __('oto.sent_by_me') : __('oto.sent_by_other', ['name' => $otherFirst]) }}</span>
                    @if ($match)
                        <a href="{{ route('kmatch.show', $match) }}" class="ko-chip ko-chip-green" style="text-decoration:none;">{{ __('oto.kmatch_from', ['score' => (int) $match->score]) }}</a>
                    @endif
                </div>
            </div>
        </div>

        {{-- Barra del percorso --}}
        @if ($journey['stopped'])
            <div class="ko-note ko-note-red ko-stopped">{{ __('oto.stopped_' . $journey['stopped']) }}</div>
        @else
            <ol class="ko-steps" aria-label="{{ __('oto.eyebrow') }}">
                @foreach ($journey['steps'] as $i => $step)
                    <li class="ko-step is-{{ $step['state'] }}" @if ($step['state'] === 'current') aria-current="step" @endif>
                        <span class="ko-dot">{{ $step['state'] === 'done' ? '✓' : ($step['state'] === 'skipped' ? '–' : $i + 1) }}</span>
                        {{ __('oto.step_' . $step['key']) }}
                        @if ($step['state'] === 'skipped') <small>{{ __('oto.step_skipped') }}</small> @endif
                    </li>
                @endforeach
            </ol>
        @endif

        <div class="ko-layout">
            <div class="ko-stack">
                {{-- ── Azione principale ─────────────────────────────────── --}}
                <section class="ko-card ko-next" id="{{ $next === 'feedback' ? 'feedback' : 'next' }}">
                    @switch($next)
                        @case('respond')
                            <h2>{{ $isRescheduled ? __('oto.next_respond_resched_title', ['name' => $otherFirst]) : __('oto.next_respond_title', ['name' => $otherFirst]) }}</h2>
                            @if ($oto->requested_at)
                                <p><strong>{{ $when }}</strong> · {{ $modeLabel }}<br>{{ __('oto.next_respond_text') }}</p>
                                <div class="ko-actions">
                                    <form method="POST" action="{{ route('one-to-ones.status', $oto) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="accepted">
                                        <button type="submit" class="ko-btn ko-btn-primary ko-btn-lg">{{ __('oto.accept') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('one-to-ones.status', $oto) }}" onsubmit="return confirm(@js(__('oto.decline_confirm')));">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="declined">
                                        <button type="submit" class="ko-btn ko-btn-danger">{{ __('oto.decline') }}</button>
                                    </form>
                                    @if ($canReschedule)
                                        <a href="#ko-reschedule" class="ko-btn" onclick="document.getElementById('ko-reschedule').open = true;">{{ __('oto.reschedule') }}</a>
                                    @endif
                                </div>
                            @else
                                <p>{{ __('oto.next_respond_choose') }}</p>
                                <form method="POST" action="{{ route('one-to-ones.status', $oto) }}" id="ko-accept-form">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="accepted">
                                    @if ($acceptSlots->isNotEmpty())
                                        <div class="ko-pills" role="radiogroup" style="margin-bottom:.9rem;">
                                            @foreach ($acceptSlots as $o)
                                                <label class="ko-pill">
                                                    <input type="radio" name="accept_at" value="{{ $o['value'] }}">
                                                    <span>
                                                        <strong>{{ ucfirst($o['at']->translatedFormat('D j M')) }}, {{ $o['at']->format('H:i') }}</strong>
                                                        <em>{{ $o['mode'] === 'online' ? __('oto.mode_online') : __('oto.mode_in_person') }}</em>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                    <div class="ko-field" style="max-width:20rem;">
                                        <label for="ko-accept-custom">{{ $acceptSlots->isNotEmpty() ? __('oto.next_respond_free') : __('oto.choose_day') }}</label>
                                        <input id="ko-accept-custom" type="datetime-local" name="accept_at_custom" class="ko-input" min="{{ now()->addHour()->format('Y-m-d\TH:i') }}">
                                    </div>
                                    <div class="ko-actions">
                                        <button type="submit" class="ko-btn ko-btn-primary ko-btn-lg">{{ __('oto.accept_selected') }}</button>
                                    </div>
                                </form>
                                <form method="POST" action="{{ route('one-to-ones.status', $oto) }}" onsubmit="return confirm(@js(__('oto.decline_confirm')));" style="margin-top:.7rem;">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="declined">
                                    <button type="submit" class="ko-btn ko-btn-danger ko-btn-sm">{{ __('oto.decline') }}</button>
                                </form>
                            @endif
                            @break

                        @case('waiting')
                            <h2>{{ __('oto.next_waiting_title', ['name' => $otherFirst]) }}</h2>
                            <p>{{ $isRescheduled ? __('oto.next_waiting_resched', ['name' => $otherFirst]) : __('oto.next_waiting_text') }}</p>
                            <div class="ko-actions">
                                <a href="{{ route('conversations.index', ['to' => $other?->id]) }}" class="ko-btn">{{ __('oto.message') }}</a>
                            </div>
                            @break

                        @case('join')
                        @case('meet')
                            <h2>{{ __('oto.next_join_title', ['when' => $oto->requested_at->translatedFormat('l j F, H:i')]) }}</h2>
                            @if ($next === 'join')
                                <p>{{ __('oto.next_join_text') }}</p>
                                <div class="ko-actions">
                                    @if ($oto->meeting_link)
                                        <a href="{{ $oto->meeting_link }}" target="_blank" rel="noopener noreferrer" class="ko-btn ko-btn-primary ko-btn-lg">{{ __('oto.join') }} ↗</a>
                                    @endif
                                    @if ($calendar)
                                        <a href="{{ route('one-to-ones.ics', $oto) }}" class="ko-btn">{{ __('oto.add_calendar') }}</a>
                                    @endif
                                </div>
                            @else
                                <p>{{ $oto->meeting_location ? __('oto.next_meet_where', ['place' => $oto->meeting_location]) : __('oto.next_meet_where_tbd') }}<br>{{ __('oto.next_meet_text') }}</p>
                                <div class="ko-actions">
                                    @if ($oto->meeting_location)
                                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($oto->meeting_location) }}" target="_blank" rel="noopener" class="ko-btn ko-btn-primary ko-btn-lg">{{ __('oto.location') }} ↗</a>
                                    @endif
                                    @if ($calendar)
                                        <a href="{{ route('one-to-ones.ics', $oto) }}" class="ko-btn">{{ __('oto.add_calendar') }}</a>
                                    @endif
                                </div>
                            @endif
                            @break

                        @case('feedback')
                            <h2>{{ __('oto.next_feedback_title', ['name' => $otherFirst]) }}</h2>
                            <p>{{ __('oto.next_feedback_text') }}</p>
                            @include('one-to-ones._feedback')
                            @break

                        @case('referral')
                            <h2>{{ __('oto.next_referral_title') }}</h2>
                            <p>{{ __('oto.next_referral_text', ['name' => $otherFirst]) }}</p>
                            <div class="ko-actions">
                                <a href="{{ $referralUrl }}" class="ko-btn ko-btn-primary ko-btn-lg">{{ __('oto.next_referral_cta') }} →</a>
                            </div>
                            @break

                        @case('done')
                            <h2>{{ __('oto.next_done_title') }}</h2>
                            <p>
                                {{ __('oto.next_done_text') }}
                                @if ($oto->status === \App\Enums\OneToOneStatus::Accepted)
                                    <br>{{ __('oto.next_done_wait', ['name' => $otherFirst]) }}
                                @endif
                            </p>
                            @if ($bookAgainUrl)
                                <div class="ko-actions"><a href="{{ $bookAgainUrl }}" class="ko-btn ko-btn-primary">{{ __('oto.book_again') }}</a></div>
                            @endif
                            @break

                        @default
                            <h2>{{ __('oto.stopped_' . ($journey['stopped'] ?? 'cancelled')) }}</h2>
                            <p>{{ __('oto.next_closed_text') }}</p>
                            @if ($bookAgainUrl)
                                <div class="ko-actions"><a href="{{ $bookAgainUrl }}" class="ko-btn ko-btn-primary">{{ __('oto.book_new') }}</a></div>
                            @endif
                    @endswitch
                </section>

                @if ($guide)
                    @include('one-to-ones._guide')
                @endif

                @if ($commitments['mine'] || $commitments['theirs'])
                    @include('one-to-ones._commitments')
                @endif

                {{-- "La tua rete è cresciuta": chi può presentarmi la persona incontrata --}}
                @if ($grown)
                    <section class="ko-card" id="rete">
                        <h2>{{ __('kmatch_network.grown_title') }}</h2>
                        <p class="ko-help" style="margin:-.4rem 0 1rem;">{{ trans_choice('kmatch_network.grown_text', $grown['total'], ['n' => $grown['total'], 'name' => $otherFirst]) }}</p>
                        <style>.kn-ask summary::-webkit-details-marker { display:none; }</style>
                        <div style="display:grid;gap:1.1rem;">
                            @foreach ($grown['people'] as $person)
                                <div style="display:grid;gap:.6rem;">
                                    @include('kmatch._network_person', ['person' => $person])
                                    @include('kmatch._ask_intro', ['target' => $person, 'via' => [$other->id => $other->name]])
                                </div>
                            @endforeach
                        </div>
                        @if ($grown['total'] > $grown['people']->count() && \App\Services\Features::enabled(\App\Services\KMatch\MemberNetwork::FLAG))
                            <p style="margin:1rem 0 0;"><a href="{{ route('kmatch.network', ['tramite' => $other->id]) }}#elenco" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_network.grown_all') }}</a></p>
                        @endif
                    </section>
                @endif

                {{-- "Vi presento": conosci qualcuno a cui presentare questa persona? --}}
                @if ($presentTo->isNotEmpty())
                    <section class="ko-card" id="presenta">
                        <h2>{{ __('kmatch_intro.offer_ask', ['name' => $otherFirst]) }}</h2>
                        <p class="ko-help" style="margin:-.4rem 0 1rem;">{{ __('kmatch_intro.offer_help') }}</p>
                        <form method="POST" action="{{ route('kmatch.presentations.offer') }}">
                            @csrf
                            <input type="hidden" name="first_id" value="{{ $other->id }}">
                            <div class="ko-field">
                                <label for="ko-present-who">{{ __('kmatch_intro.offer_to', ['name' => $otherFirst]) }}</label>
                                <select id="ko-present-who" name="second_id" class="ko-input" required style="color-scheme:dark;">
                                    <option value="">{{ __('kmatch_intro.offer_choose') }}</option>
                                    @foreach ($presentTo as $person)
                                        <option value="{{ $person->id }}" @selected((int) old('second_id') === $person->id)>{{ $person->name }}{{ ($job = $person->memberProfile?->professions->first()?->name) ? ' · ' . $job : '' }}</option>
                                    @endforeach
                                </select>
                                @error('second_id') <p class="ko-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
                            </div>
                            <div class="ko-field">
                                <label for="ko-present-note">{{ __('kmatch_intro.offer_note') }}</label>
                                <textarea id="ko-present-note" name="note" rows="2" minlength="10" maxlength="300" required class="ko-input" placeholder="{{ __('kmatch_intro.note_placeholder') }}">{{ old('note') }}</textarea>
                                @error('note') <p class="ko-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
                            </div>
                            <button type="submit" class="ko-btn ko-btn-primary">{{ __('kmatch_intro.offer_submit') }}</button>
                        </form>
                    </section>
                @endif

                {{-- Feedback già dato: si può modificare --}}
                @if ($canFeedback && $next !== 'feedback' && $journey['my_ref'])
                    <section class="ko-card" id="feedback">
                        <details class="ko-details" @if ($errors->any()) open @endif>
                            <summary>{{ __('oto.fb_edit') }}</summary>
                            <div>@include('one-to-ones._feedback')</div>
                        </details>
                    </section>
                @endif

                {{-- ── Dettagli ─────────────────────────────────────────── --}}
                <section class="ko-card">
                    <h2>{{ __('oto.details_title') }}</h2>
                    <dl class="ko-dl">
                        <div><dt>{{ __('oto.when') }}</dt><dd>{{ $when }}</dd></div>
                        <div><dt>{{ __('oto.mode') }}</dt><dd>{{ $modeLabel }}</dd></div>
                        @if ($oto->meeting_mode === 'online' && $oto->meeting_link)
                            <div><dt>{{ __('oto.video') }}</dt><dd><a href="{{ $oto->meeting_link }}" target="_blank" rel="noopener noreferrer" class="ko-link">{{ $oto->meeting_link }}</a></dd></div>
                        @endif
                        @if ($oto->meeting_location)
                            <div><dt>{{ __('oto.location') }}</dt><dd>{{ $oto->meeting_location }}</dd></div>
                        @endif
                        @if ($calendar)
                            <div><dt>{{ __('oto.calendar') }}</dt><dd class="ko-actions" style="gap:.8rem;">
                                <a href="{{ \App\Services\Calendar\IcsCalendar::googleUrl($calendar) }}" target="_blank" rel="noopener" class="ko-link">{{ __('calendar.google') }}</a>
                                <a href="{{ \App\Services\Calendar\IcsCalendar::outlookUrl($calendar) }}" target="_blank" rel="noopener" class="ko-link">{{ __('calendar.outlook') }}</a>
                                <a href="{{ route('one-to-ones.ics', $oto) }}" class="ko-link">{{ __('calendar.download_ics') }}</a>
                            </dd></div>
                        @endif
                    </dl>
                    <hr class="ko-sep">
                    <h3>{{ __('oto.goal') }}</h3>
                    <p class="ko-text">{{ $oto->goal ?: '—' }}</p>
                    @if ($oto->pre_notes)
                        <h3 style="margin-top:.9rem;">{{ __('oto.pre_notes') }}</h3>
                        <p class="ko-text">{{ $oto->pre_notes }}</p>
                    @endif
                    @if ($oto->post_notes)
                        <h3 style="margin-top:.9rem;">{{ __('oto.post_notes') }}</h3>
                        <p class="ko-text">{{ $oto->post_notes }}</p>
                    @endif
                    @if ($sharedFollowUp)
                        <h3 style="margin-top:.9rem;">{{ __('oto.followup') }}</h3>
                        <p class="ko-text">{{ $sharedFollowUp }}</p>
                    @endif
                    @if ($privateNote)
                        <h3 style="margin-top:.9rem;">{{ __('oto.private_note') }}</h3>
                        <p class="ko-text">{{ $privateNote }}</p>
                        <p class="ko-help">{{ __('oto.private_help') }}</p>
                    @endif
                </section>

                {{-- ── Note e dettagli (in secondo piano) ──────────────── --}}
                <section class="ko-card">
                    <details class="ko-details">
                        <summary>{{ __('oto.notes_title') }}</summary>
                        <div>
                            <form method="POST" action="{{ route('one-to-ones.status', $oto) }}">
                                @csrf @method('PATCH')
                                @if ($isRequester)
                                    @if ($oto->meeting_mode === 'online')
                                        <div class="ko-field">
                                            <label for="ko-n-link">{{ __('oto.video') }}</label>
                                            <input id="ko-n-link" type="url" name="meeting_link" maxlength="500" class="ko-input" value="{{ $oto->meeting_link }}" placeholder="{{ __('oto.link_ph') }}">
                                        </div>
                                    @else
                                        <div class="ko-field">
                                            <label for="ko-n-loc">{{ __('oto.location') }}</label>
                                            <input id="ko-n-loc" type="text" name="meeting_location" maxlength="255" class="ko-input" value="{{ $oto->meeting_location }}" placeholder="{{ __('oto.location_ph') }}">
                                        </div>
                                    @endif
                                    <div class="ko-field">
                                        <label for="ko-n-fu">{{ __('oto.followup') }}</label>
                                        <textarea id="ko-n-fu" name="follow_up_notes" rows="2" maxlength="2000" class="ko-input" placeholder="{{ __('oto.followup_ph') }}">{{ $sharedFollowUp }}</textarea>
                                    </div>
                                @else
                                    <div class="ko-field">
                                        <label for="ko-n-post">{{ __('oto.post_notes') }}</label>
                                        <textarea id="ko-n-post" name="post_notes" rows="2" maxlength="2000" class="ko-input" placeholder="{{ __('oto.post_notes_ph') }}">{{ $oto->post_notes }}</textarea>
                                    </div>
                                @endif
                                <div class="ko-field">
                                    <label for="ko-n-priv">{{ __('oto.private_note') }}</label>
                                    <textarea id="ko-n-priv" name="private_note" rows="2" maxlength="2000" class="ko-input" placeholder="{{ __('oto.private_ph') }}">{{ $privateNote }}</textarea>
                                    <p class="ko-help">{{ __('oto.private_help') }}</p>
                                </div>
                                <button type="submit" class="ko-btn">{{ __('oto.save') }}</button>
                            </form>
                        </div>
                    </details>
                </section>

                {{-- ── Altre azioni: sposta, annulla ───────────────────── --}}
                @if ($canReschedule || $oto->canBeCancelledBy($me))
                    <section class="ko-card">
                        <h3>{{ __('oto.more_title') }}</h3>
                        @if ($canReschedule)
                            <details class="ko-details" id="ko-reschedule" @if ($errors->has('propose_new_datetime')) open @endif>
                                <summary>{{ __('oto.reschedule') }}</summary>
                                <div>
                                    <form method="POST" action="{{ route('one-to-ones.status', $oto) }}">
                                        @csrf @method('PATCH')
                                        <p class="ko-help" style="margin-bottom:.7rem;">{{ __('oto.reschedule_help') }}</p>
                                        <div class="ko-field" style="max-width:20rem;">
                                            <label for="ko-resched">{{ __('oto.reschedule_when') }}</label>
                                            <input id="ko-resched" type="datetime-local" name="propose_new_datetime" required class="ko-input" min="{{ now()->addHour()->format('Y-m-d\TH:i') }}">
                                        </div>
                                        <button type="submit" class="ko-btn">{{ __('oto.reschedule') }}</button>
                                    </form>
                                </div>
                            </details>
                        @endif
                        @if ($oto->canBeCancelledBy($me))
                            <hr class="ko-sep">
                            <form method="POST" action="{{ route('one-to-ones.status', $oto) }}" onsubmit="return confirm(@js(__('one_to_one.cancel_title') . '?'));">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="cancelled">
                                <p class="ko-help" style="margin-bottom:.6rem;">{{ __('one_to_one.cancel_hint') }}</p>
                                <button type="submit" class="ko-btn ko-btn-danger ko-btn-sm">{{ __('one_to_one.cancel_title') }}</button>
                            </form>
                        @endif
                    </section>
                @endif
            </div>

            {{-- ── Colonna laterale ──────────────────────────────────────── --}}
            <aside class="ko-stack">
                <section class="ko-card">
                    <h3>{{ __('oto.person_title') }}</h3>
                    <div style="display:flex;align-items:center;gap:.75rem;">
                        @if ($avatar)
                            <img src="{{ $avatar }}" alt="" class="ko-avatar ko-avatar-sm">
                        @else
                            <span class="ko-avatar ko-avatar-sm" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $other?->name, 0, 1)) }}</span>
                        @endif
                        <div>
                            <strong>{{ $other?->name }}</strong>
                            <div class="ko-small ko-muted">{{ collect([$profession, $p?->company_name, $p?->city?->name])->filter()->join(' · ') }}</div>
                        </div>
                    </div>
                    <div class="ko-actions" style="margin-top:1rem;">
                        @if ($profileUrl)
                            <a href="{{ $profileUrl }}" class="ko-btn ko-btn-sm">{{ __('oto.view_profile') }}</a>
                        @endif
                        @if ($other)
                            <a href="{{ route('conversations.index', ['to' => $other->id]) }}" class="ko-btn ko-btn-sm">{{ __('oto.message') }}</a>
                        @endif
                    </div>
                </section>

                @php
                    $myRef = $journey['my_ref'];
                    $theirRef = $oto->status === \App\Enums\OneToOneStatus::Completed ? $journey['their_ref'] : null;
                @endphp
                @if ($myRef || $theirRef)
                    <section class="ko-card ko-stack" style="gap:.7rem;">
                        @foreach ([[$myRef, __('oto.your_review')], [$theirRef, __('oto.their_review', ['name' => $otherFirst])]] as [$r, $title])
                            @if ($r)
                                <div class="ko-review">
                                    <h3>{{ $title }}</h3>
                                    @if ($r->rating)<div class="ko-review-stars" aria-label="{{ $r->rating }}/5">{{ str_repeat('★', $r->rating) }}<span style="opacity:.25;">{{ str_repeat('★', 5 - $r->rating) }}</span></div>@endif
                                    @if (! empty($r->tags))
                                        <div class="ko-chips" style="margin-top:.35rem;">
                                            @foreach ($r->tags as $tag)<span class="ko-chip">{{ __('oto.tags.' . $tag) }}</span>@endforeach
                                        </div>
                                    @endif
                                    @if ($r->content)<p class="ko-text ko-small" style="margin-top:.45rem;">“{{ $r->content }}”</p>@endif
                                    @if ($r === $myRef && $r->opportunity)<p class="ko-help" style="margin-top:.35rem;color:#b5e27a;">{{ __('oto.opportunity_yes') }}</p>@endif
                                </div>
                            @endif
                        @endforeach
                    </section>
                @endif

                <section class="ko-card">
                    <h3>{{ __('oto.history_title') }}</h3>
                    @php
                        $myDone = $isRequester ? $oto->requester_completed_at : $oto->recipient_completed_at;
                        $otherDone = $isRequester ? $oto->recipient_completed_at : $oto->requester_completed_at;
                    @endphp
                    <ul class="ko-timeline">
                        <li>{{ __('oto.history_created', ['date' => $oto->created_at->translatedFormat('j F Y, H:i')]) }}</li>
                        @if ($myDone)<li>{{ __('oto.history_confirmed_me', ['date' => $myDone->translatedFormat('j F Y')]) }}</li>@endif
                        @if ($otherDone)<li>{{ __('oto.history_confirmed_other', ['name' => $otherFirst, 'date' => $otherDone->translatedFormat('j F Y')]) }}</li>@endif
                        @if ($oto->completed_at)<li>{{ __('oto.history_completed', ['date' => $oto->completed_at->translatedFormat('j F Y')]) }}</li>@endif
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>

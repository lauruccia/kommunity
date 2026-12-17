<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @php
        $p = $other?->memberProfile;
        $firstName = explode(' ', trim((string) $other?->name))[0];
        $reasons = \App\Notifications\KMatchText::reasons($match, $other?->name);
        $profileUrl = $other?->memberOnepage?->slug ? route('members.show', $other->memberOnepage->slug) : null;
        $otoState = $match->oneToOneState();
        $contactText = __('kmatch.message_default', ['name' => $firstName, 'score' => $match->score]);
        $waNumber = ($p?->show_whatsapp && $p?->allow_whatsapp_contact && $p?->whatsapp_number) ? preg_replace('/\D+/', '', (string) $p->whatsapp_number) : null;
        $phone = ($p?->show_phone && $p?->phone) ? (string) $p->phone : null;
        $email = ($p?->show_email && $other?->email) ? (string) $other->email : null;
        $canAct = (in_array($match->status, [\App\Models\MemberMatch::STATUS_PROPOSED, \App\Models\MemberMatch::STATUS_SEEN, \App\Models\MemberMatch::STATUS_CONTACTED, \App\Models\MemberMatch::STATUS_EXPIRED], true) && ! $match->one_to_one_request_id)
            || ($match->status === \App\Models\MemberMatch::STATUS_BOOKED && $otoState === 'cancelled');
    @endphp

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>

        <div class="km-dark-panel km-match-hero">
            @include('kmatch._avatar', ['user' => $other, 'size' => 'km-avatar-lg'])
            <div style="flex:1;min-width:220px;">
                <p class="km-eyebrow">{{ __('kmatch.eyebrow') }} · {{ $match->displayStatusLabel() }}</p>
                <h1>{{ __('kmatch.show_title', ['name' => $other?->name]) }}</h1>
                <p class="km-muted" style="margin:0;font-size:.9rem;">
                    {{ $p?->professions->pluck('name')->join(', ') }}
                    @if ($p?->company_name) · {{ $p->company_name }} @endif
                    @if ($p?->city) · {{ $p->city->name }} @endif
                </p>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-top:.5rem;">
                    @if ($otherLevel)
                        @include('kmatch._badge', ['level' => $otherLevel])
                    @endif
                    @if ($criterion = ($match->breakdown['criterion'] ?? null))
                        <span class="km-help" style="margin:0;">{{ __('kmatch_guide.criterion_' . $criterion) }}</span>
                    @endif
                </div>
            </div>
            <div style="text-align:center;">
                <div class="km-score-ring km-score-ring-lg" style="--p: {{ $match->score }};"><span>{{ $match->score }}%</span></div>
                <div class="km-help" style="margin-top:.3rem;">{{ __('kmatch.affinity') }}</div>
            </div>
        </div>

        <div class="km-match-layout">
            <div style="display:grid;gap:1rem;">
                <section class="km-dark-card km-box">
                    <h2>{{ __('kmatch.why_title') }}</h2>
                    <ul class="km-reasons">
                        @foreach ($reasons as $reason)
                            <li>{{ $reason }}</li>
                        @endforeach
                    </ul>
                </section>

                @if ($mutual->isNotEmpty())
                    <section class="km-dark-card km-box">
                        <h2>{{ __('kmatch_guide.mutual_title') }}</h2>
                        <p class="km-muted">{{ __('kmatch_guide.mutual_help', ['name' => $firstName]) }}</p>
                        <div style="display:flex;flex-wrap:wrap;gap:.8rem;">
                            @foreach ($mutual as $friend)
                                <div style="display:flex;align-items:center;gap:.45rem;">
                                    @include('kmatch._avatar', ['user' => $friend])
                                    <span style="color:var(--km-text);font-size:.9rem;">{{ $friend->name }}</span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="km-dark-card km-box">
                    <h2>{{ __('kmatch.about_title') }} {{ $firstName }}</h2>
                    @if ($p?->short_bio || $p?->bio)
                        <p>{{ \Illuminate\Support\Str::limit(strip_tags((string) ($p->short_bio ?: $p->bio)), 420) }}</p>
                    @endif
                    @if ($p?->services)
                        <p><strong style="color:var(--km-text);">{{ __('kmatch.services') }}:</strong> {{ \Illuminate\Support\Str::limit(strip_tags((string) $p->services), 300) }}</p>
                    @endif
                    @if ($p?->companyInterestTypes?->isNotEmpty())
                        <div class="km-slot-list">
                            @foreach ($p->companyInterestTypes as $type)
                                <span class="km-badge">{{ $type->name }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if ($profileUrl)
                        <a href="{{ $profileUrl }}" class="km-cta-secondary">{{ __('kmatch.profile_link') }}</a>
                    @endif
                </section>
            </div>

            <div style="display:grid;gap:1rem;">
                @if ($canAct && ! $match->one_to_one_request_id)
                    <section class="km-dark-card km-box" style="border:1px solid rgba(139,197,63,.45);">
                        <h2>{{ __('kmatch.contact_title') }}</h2>
                        <p>{{ __('kmatch.contact_help', ['name' => $firstName]) }}</p>
                        @if ($waNumber || $phone || $email)
                            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin:.6rem 0 .2rem;">
                                @if ($waNumber)
                                    <a href="https://wa.me/{{ $waNumber }}?text={{ rawurlencode($contactText) }}" target="_blank" rel="noopener" class="km-cta-primary" style="background:#25d366;border-color:#25d366;color:#04210f;">WhatsApp</a>
                                @endif
                                @if ($email)
                                    <a href="mailto:{{ $email }}?subject={{ rawurlencode(__('kmatch.contact_mail_subject')) }}&body={{ rawurlencode($contactText) }}" class="km-cta-secondary">{{ __('kmatch.contact_email') }}</a>
                                @endif
                                @if ($phone)
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="km-cta-secondary">{{ __('kmatch.contact_call') }} {{ $phone }}</a>
                                @endif
                            </div>
                            @if ($email)
                                <p class="km-help" style="margin:.3rem 0 0;">{{ $email }}</p>
                            @endif
                        @else
                            <p class="km-help">{{ __('kmatch.contact_none', ['name' => $firstName]) }}</p>
                        @endif
                    </section>
                @endif

                @if ($match->oneToOneRequest)
                    <section class="km-dark-card km-box">
                        <h2>{{ __('kmatch.oto_' . $otoState) }}</h2>
                        <p>{{ optional($match->oneToOneRequest->requested_at)->translatedFormat('l d F Y, H:i') }}</p>
                        @if (in_array($otoState, ['pending', 'rescheduled'], true))
                            <p class="km-help">{{ __('kmatch.oto_' . $otoState . '_help', ['name' => $firstName]) }}</p>
                        @endif
                        <a href="{{ route('one-to-ones.index', ['request' => $match->one_to_one_request_id]) }}" class="km-cta-primary">One-to-One →</a>
                    </section>
                @endif

                @if ($canAct)
                    <section class="km-dark-card km-box">
                        <h2>{{ __('kmatch.book_title') }}</h2>
                        <p class="km-label" style="margin:0 0 .3rem;">{{ __('kmatch.slots_title') }}</p>
                        @if ($slots->isEmpty())
                            <p class="km-help">{{ __('kmatch.slots_none') }}</p>
                        @else
                            <div class="km-slot-list">
                                @foreach ($slots as $slot)
                                    <button type="button" class="km-badge km-slot-pick" data-weekday="{{ (int) $slot->weekday }}" data-time="{{ substr((string) $slot->starts_at, 0, 5) }}" data-mode="{{ $slot->meeting_mode }}" title="{{ __('kmatch.slot_pick') }}">
                                        {{ ucfirst(\Illuminate\Support\Carbon::now()->startOfWeek()->addDays(((int) $slot->weekday) - 1)->translatedFormat('l')) }}
                                        {{ substr((string) $slot->starts_at, 0, 5) }}–{{ substr((string) $slot->ends_at, 0, 5) }}
                                        · {{ $slot->meeting_mode === 'online' ? 'online' : __('kmatch.mode_in_person') }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                        <form method="POST" action="{{ route('one-to-ones.store') }}">
                            @csrf
                            <input type="hidden" name="recipient_id" value="{{ $other->id }}">
                            <input type="hidden" name="redirect_to" value="kmatch">
                            <div class="km-form-row">
                                <label for="km-when">{{ __('kmatch.book_when') }}</label>
                                <input id="km-when" type="datetime-local" name="requested_at" class="km-dark-input" min="{{ now()->format('Y-m-d\TH:i') }}">
                                <span class="km-help">{{ __('kmatch.book_when_help', ['name' => $firstName]) }}</span>
                            </div>
                            <div class="km-form-row">
                                <label for="km-mode">{{ __('kmatch.book_mode') }}</label>
                                <select id="km-mode" name="meeting_mode" class="km-dark-input">
                                    <option value="online">{{ __('kmatch.mode_online') }}</option>
                                    <option value="in_person">{{ __('kmatch.mode_in_person') }}</option>
                                </select>
                            </div>
                            <div class="km-form-row">
                                <label for="km-goal">{{ __('kmatch.book_goal') }}</label>
                                <textarea id="km-goal" name="goal" rows="3" maxlength="1000" class="km-dark-input" required>{{ __('kmatch.book_goal_default', ['score' => $match->score]) }}</textarea>
                            </div>
                            <button type="submit" class="km-cta-primary">{{ __('kmatch.book_submit') }}</button>
                        </form>
                    </section>

                    <section class="km-dark-card km-box">
                        <details class="km-details">
                            <summary>{{ __('kmatch.message_title') }}</summary>
                            <form method="POST" action="{{ route('conversations.start') }}">
                                @csrf
                                <input type="hidden" name="recipient_id" value="{{ $other->id }}">
                                <div class="km-form-row">
                                    <textarea name="message" rows="5" maxlength="3000" class="km-dark-input" required>{{ __('kmatch.message_default', ['name' => $firstName, 'score' => $match->score]) }}</textarea>
                                </div>
                                <button type="submit" class="km-cta-secondary">{{ __('kmatch.message_submit') }}</button>
                            </form>
                        </details>
                    </section>
                @endif

                @if ($match->isOpen() && $match->expires_at)
                    <section class="km-dark-card km-box">
                        <h2>{{ __('kmatch.deadline_title') }}</h2>
                        <p>{{ __('kmatch.deadline_line', ['date' => $match->expires_at->translatedFormat('l j F Y')]) }}</p>
                        @if (($left = $match->postponeWeeksLeft()) > 0)
                            <details class="km-details">
                                <summary>{{ __('kmatch.postpone_title') }}</summary>
                                <p class="km-help">{{ __('kmatch.postpone_help', ['weeks' => $left]) }}</p>
                                <form method="POST" action="{{ route('kmatch.postpone', $match) }}" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;">
                                    @csrf
                                    <select name="weeks" class="km-dark-input" style="width:auto;">
                                        @for ($w = 1; $w <= $left; $w++)
                                            <option value="{{ $w }}">{{ trans_choice('kmatch.postpone_weeks', $w, ['n' => $w]) }}</option>
                                        @endfor
                                    </select>
                                    <button type="submit" class="km-cta-secondary">{{ __('kmatch.postpone_submit') }}</button>
                                </form>
                            </details>
                        @else
                            <p class="km-help">{{ __('kmatch.postpone_used') }}</p>
                        @endif
                    </section>
                @endif

                @if ($canReportNoResp)
                    <section class="km-dark-card km-box">
                        <details class="km-details">
                            <summary>{{ __('kmatch.no_response_title') }}</summary>
                            <p>{{ __('kmatch.no_response_help', ['name' => $firstName, 'days' => \App\Models\MemberMatch::NO_RESPONSE_GRACE_DAYS]) }}</p>
                            <form method="POST" action="{{ route('kmatch.no-response', $match) }}">
                                @csrf
                                <button type="submit" class="km-cta-secondary">{{ __('kmatch.no_response_submit') }}</button>
                            </form>
                        </details>
                    </section>
                @endif

                @if ($match->isOpen())
                    <section class="km-dark-card km-box">
                        <details class="km-details">
                            <summary>{{ __('kmatch.decline_title') }}</summary>
                            <p>{{ __('kmatch.decline_help') }}</p>
                            <form method="POST" action="{{ route('kmatch.decline', $match) }}">
                                @csrf
                                <div class="km-form-row">
                                    <label for="km-decline">{{ __('kmatch.decline_reason') }}</label>
                                    <select id="km-decline" name="decline_reason" class="km-dark-input" required>
                                        @foreach (\App\Models\MemberMatch::DECLINE_REASONS as $reason)
                                            <option value="{{ $reason }}">{{ __('kmatch.reason_' . $reason) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="km-cta-secondary">{{ __('kmatch.decline_submit') }}</button>
                            </form>
                        </details>
                    </section>
                @endif

                @if ($pendingUntil = $match->feedbackPendingUntil())
                    <section class="km-dark-card km-box" id="feedback">
                        <h2>{{ __('kmatch.feedback_title') }}</h2>
                        <p class="km-muted">{{ __('kmatch.feedback_after', ['date' => $pendingUntil->translatedFormat('l j F Y, H:i')]) }}</p>
                    </section>
                @elseif ($otoState === 'confirmed' && ! $match->canGiveFeedback())
                    <section class="km-dark-card km-box" id="feedback">
                        <h2>{{ __('kmatch.feedback_title') }}</h2>
                        <p class="km-muted">{{ __('kmatch.feedback_after_undated') }}</p>
                    </section>
                @endif

                @if ($match->canGiveFeedback())
                    <section class="km-dark-card km-box" id="feedback">
                        <h2>{{ __('kmatch.feedback_title') }}</h2>
                        @if ($match->feedback_at)
                            <p>{{ __('kmatch.feedback_given', ['date' => $match->feedback_at->format('d/m/Y')]) }} {{ str_repeat('★', (int) $match->feedback_rating) }}</p>
                        @else
                            <form method="POST" action="{{ route('kmatch.feedback', $match) }}">
                                @csrf
                                <div class="km-form-row">
                                    <span class="km-label">{{ __('kmatch.feedback_rating') }}</span>
                                    <div class="km-stars">
                                        @for ($i = 5; $i >= 1; $i--)
                                            <input type="radio" id="km-star-{{ $i }}" name="feedback_rating" value="{{ $i }}" required>
                                            <label for="km-star-{{ $i }}" title="{{ __('kmatch.star_' . $i) }}">★</label>
                                        @endfor
                                    </div>
                                    <p class="km-help" id="km-star-meaning" style="margin:.3rem 0 0;min-height:1.2em;"></p>
                                    <ul class="km-help" style="margin:.4rem 0 0;padding-left:1rem;line-height:1.5;">
                                        @for ($i = 5; $i >= 1; $i--)
                                            <li><strong style="color:var(--km-text);">{{ str_repeat('★', $i) }}</strong> {{ __('kmatch.star_' . $i) }}</li>
                                        @endfor
                                    </ul>
                                </div>
                                <div class="km-form-row">
                                    <span class="km-label">{{ __('kmatch.feedback_opportunity') }}</span>
                                    <div class="km-radio-group">
                                        <label class="km-radio"><input type="radio" name="feedback_opportunity" value="1"> <span>{{ __('kmatch.yes') }}</span></label>
                                        <label class="km-radio"><input type="radio" name="feedback_opportunity" value="0"> <span>{{ __('kmatch.no') }}</span></label>
                                    </div>
                                </div>
                                <div class="km-form-row">
                                    <label for="km-note">{{ __('kmatch.feedback_note') }}</label>
                                    <textarea id="km-note" name="feedback_note" rows="2" maxlength="1000" class="km-dark-input">{{ old('feedback_note') }}</textarea>
                                    @error('feedback_note') <span class="km-help" style="color:#fca5a5;">{{ $message }}</span> @enderror
                                </div>
                                <label class="km-toggle-row" style="border:0;padding:.2rem 0 .2rem;">
                                    <input type="checkbox" name="another" value="1" @checked(old('another'))>
                                    <strong>{{ __('kmatch.feedback_another') }}</strong>
                                </label>
                                <p class="km-help" style="margin:0 0 .8rem;">{{ __('kmatch.replacement_help', ['max' => \App\Models\MemberMatch::REPLACEMENT_MAX_RATING, 'min' => \App\Models\MemberMatch::REPLACEMENT_MIN_REASON]) }}</p>
                                <button type="submit" class="km-cta-primary">{{ __('kmatch.feedback_submit') }}</button>
                            </form>
                        @endif
                    </section>
                @endif
            </div>
        </div>
    </div>
    @push('scripts')
    <script>
        // Stelle: mostra il significato del voto scelto
        (function () {
            var out = document.getElementById('km-star-meaning');
            var meanings = @json(collect(range(1, 5))->mapWithKeys(fn ($i) => [$i => __('kmatch.star_' . $i)]));
            document.querySelectorAll('input[name="feedback_rating"]').forEach(function (r) {
                r.addEventListener('change', function () { if (out) out.textContent = meanings[r.value] || ''; });
            });
        })();

        // Clic su una disponibilità → compila data (prossima occorrenza) e modalità
        document.querySelectorAll('.km-slot-pick').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var wd = parseInt(btn.dataset.weekday, 10), hm = btn.dataset.time.split(':');
                var d = new Date(), today = d.getDay() === 0 ? 7 : d.getDay();
                var add = (wd - today + 7) % 7;
                d.setDate(d.getDate() + add);
                d.setHours(parseInt(hm[0], 10), parseInt(hm[1], 10), 0, 0);
                if (d <= new Date()) d.setDate(d.getDate() + 7);
                var pad = function (n) { return String(n).padStart(2, '0'); };
                var when = document.getElementById('km-when'), mode = document.getElementById('km-mode');
                if (when) when.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
                if (mode) mode.value = btn.dataset.mode;
                document.querySelectorAll('.km-slot-pick').forEach(function (b) { b.classList.remove('is-active'); });
                btn.classList.add('is-active');
            });
        });
    </script>
    @endpush
</x-app-layout>

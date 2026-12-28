<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('gift_meeting.title') }}</h1>
            <p>{{ __('gift_meeting.intro') }}</p>
        </div>

        @if ($asked->isNotEmpty())
            <p class="km-section-title">{{ __('gift_meeting.asked_section') }}</p>
            <div style="display:grid;gap:1rem;margin-bottom:1.8rem;">
                @foreach ($asked as $invite)
                    <article class="km-dark-card km-box" style="border:1px solid rgba(139,197,63,.45);">
                        <div style="display:flex;align-items:center;gap:.7rem;">
                            @include('kmatch._avatar', ['user' => $invite->user])
                            <p style="margin:0;min-width:0;overflow-wrap:anywhere;">{{ __('gift_meeting.asked_line', ['name' => $invite->user?->name, 'guest' => $invite->guest_name, 'job' => $invite->guest_job]) }}</p>
                        </div>
                        <p style="margin:.8rem 0;font-style:italic;overflow-wrap:anywhere;">“{{ $invite->reason }}”</p>
                        <form method="POST" action="{{ route('gift-meetings.answer', $invite) }}" style="display:flex;gap:.5rem;flex-wrap:wrap;">
                            @csrf
                            <button type="submit" name="action" value="accept" class="km-cta-primary">{{ __('gift_meeting.accept') }}</button>
                            <button type="submit" name="action" value="decline" class="km-cta-secondary">{{ __('gift_meeting.decline') }}</button>
                        </form>
                        <p class="km-help" style="margin:.6rem 0 0;">{{ __('gift_meeting.asked_private') }}</p>
                    </article>
                @endforeach
            </div>
        @endif

        @if ($guests->isNotEmpty())
            <p class="km-section-title">{{ __('gift_meeting.guests_section') }}</p>
            <div style="display:grid;gap:1rem;margin-bottom:1.8rem;">
                @foreach ($guests as $invite)
                    @php
                        $times = \App\Services\KMatch\GiftGuests::proposals($invite);
                        $upcoming = $invite->hasUpcomingMeeting();
                    @endphp
                    <article class="km-dark-card km-box" @if ($times->isNotEmpty()) style="border:1px solid rgba(139,197,63,.45);" @endif>
                        <strong style="color:var(--km-text);overflow-wrap:anywhere;">{{ $invite->guest_name }} · {{ $invite->guest_job }}</strong>
                        <p class="km-help" style="margin:.2rem 0 .7rem;">{{ __('gift_meeting.guests_by', ['name' => $invite->user?->name]) }}</p>
                        @if ($invite->meeting_at)
                            <p style="margin:0 0 .8rem;">{{ __($upcoming ? 'gift_meeting.guest_booked' : 'gift_meeting.guest_met') }} <strong>{{ $invite->meeting_at->translatedFormat('l j F, H:i') }}</strong></p>
                        @elseif ($times->isNotEmpty())
                            <p style="margin:0 0 .8rem;">{{ __('gift_meeting.guest_proposed') }}</p>
                        @else
                            <p class="km-muted" style="margin:0 0 .8rem;">{{ __('gift_meeting.guest_waiting', ['date' => $invite->expires_at->translatedFormat('j F')]) }}</p>
                        @endif
                        @if ($invite->note && ($upcoming || $times->isNotEmpty()))
                            <p style="margin:0 0 .8rem;font-style:italic;overflow-wrap:anywhere;">“{{ $invite->note }}”</p>
                        @endif
                        <form method="POST" action="{{ route('gift-meetings.meeting', $invite) }}" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;">
                            @csrf
                            @if ($invite->meeting_at?->gt(now()->subHours(2)) && $invite->meeting_link)
                                <a href="{{ $invite->meeting_link }}" target="_blank" rel="noopener" class="km-cta-primary">{{ __('gift_meeting.open_video') }}</a>
                            @endif
                            @if (! $invite->meeting_at && $times->isNotEmpty())
                                <input type="hidden" name="action" value="choose">
                                @foreach ($times as $at)
                                    <button type="submit" name="time" value="{{ $at->format('Y-m-d H:i') }}" class="km-cta-primary">{{ $at->translatedFormat('D j M, H:i') }}</button>
                                @endforeach
                                <button type="submit" name="action" value="other_times" class="km-cta-secondary">{{ __('gift_meeting.other_times') }}</button>
                            @endif
                            @if ($upcoming)
                                <button type="submit" name="action" value="cancel" class="km-cta-secondary">{{ __('gift_meeting.cancel') }}</button>
                            @endif
                            @if (! $invite->meeting_at || $upcoming)
                                <button type="submit" name="action" value="withdraw" data-gift-confirm="{{ __('gift_meeting.withdraw_sure') }}"
                                        style="background:none;border:0;padding:.5rem;color:inherit;opacity:.75;text-decoration:underline;cursor:pointer;font-size:.88rem;">{{ __('gift_meeting.withdraw') }}</button>
                            @endif
                        </form>
                    </article>
                @endforeach
            </div>
        @endif

        @if ($members->isEmpty())
            <div class="km-dark-card km-box">
                <p style="margin:0 0 .9rem;">{{ __('gift_meeting.no_members') }}</p>
                <a href="{{ route('my.invites') }}" class="km-cta-secondary">{{ __('gift_meeting.plain_invite') }}</a>
            </div>
        @else
            <form method="POST" action="{{ route('gift-meetings.store') }}" class="km-dark-card km-box">
                @csrf
                <h2>{{ __('gift_meeting.new_title') }}</h2>
                <ol class="km-muted" aria-label="{{ __('gift_meeting.how') }}" style="margin:0 0 1.2rem;padding-left:1.2rem;list-style:decimal;display:grid;gap:.25rem;font-size:.92rem;line-height:1.5;">
                    @foreach ([1, 2, 3, 4] as $step)
                        <li>{{ __('gift_meeting.how_' . $step, ['days' => $days]) }}</li>
                    @endforeach
                </ol>
                <div style="display:grid;gap:.2rem 1rem;align-items:start;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));">
                    <div class="km-form-row">
                        <label for="gm-guest">{{ __('gift_meeting.guest_name') }}</label>
                        <input id="gm-guest" type="text" name="guest_name" maxlength="40" required autocomplete="off" class="km-dark-input" style="font-size:16px;" value="{{ old('guest_name') }}">
                        @error('guest_name') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @enderror
                    </div>
                    <div class="km-form-row">
                        <label for="gm-email">{{ __('gift_meeting.guest_email') }}</label>
                        <input id="gm-email" type="email" name="guest_email" maxlength="255" required autocomplete="off" class="km-dark-input" style="font-size:16px;" value="{{ old('guest_email') }}">
                        @error('guest_email') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @else <p class="km-help">{{ __('gift_meeting.guest_email_help') }}</p> @enderror
                    </div>
                    <div class="km-form-row">
                        <label for="gm-job">{{ __('gift_meeting.guest_job') }}</label>
                        <input id="gm-job" type="text" name="guest_job" maxlength="100" required autocomplete="off" class="km-dark-input" style="font-size:16px;" placeholder="{{ __('gift_meeting.guest_job_ph') }}" value="{{ old('guest_job') }}">
                        @error('guest_job') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @enderror
                    </div>
                <div class="km-form-row">
                    <label for="gm-member">{{ __('gift_meeting.member') }}</label>
                    <select id="gm-member" name="member_id" required class="km-dark-input" style="font-size:16px;">
                        <option value="">{{ __('kmatch_intro.offer_choose') }}</option>
                        @foreach ($members as $person)
                            <option value="{{ $person->id }}" @selected((int) old('member_id') === $person->id)>{{ $person->name }}{{ ($job = $person->memberProfile?->professions->first()?->name) ? ' · ' . $job : '' }}</option>
                        @endforeach
                    </select>
                    @error('member_id') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @enderror
                </div>
                </div>
                <div class="km-form-row">
                    <label for="gm-reason">{{ __('gift_meeting.reason') }}</label>
                    <textarea id="gm-reason" name="reason" rows="2" minlength="10" maxlength="300" required class="km-dark-input" style="font-size:16px;" placeholder="{{ __('gift_meeting.reason_ph') }}">{{ old('reason') }}</textarea>
                    @error('reason') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @else <p class="km-help">{{ __('gift_meeting.reason_help') }}</p> @enderror
                </div>
                <label style="display:flex;gap:.6rem;align-items:flex-start;margin:0 0 1rem;cursor:pointer;color:var(--km-text);font-size:.95rem;line-height:1.45;">
                    <input type="checkbox" name="agreed" value="1" required @checked(old('agreed')) style="margin-top:.2rem;width:1.1rem;height:1.1rem;flex:0 0 auto;accent-color:#8bc53f;">
                    <span>{{ __('gift_meeting.agreed') }}</span>
                </label>
                @error('agreed') <p class="km-help" role="alert" style="color:#fca5a5;margin:-.6rem 0 1rem;">{{ $message }}</p> @enderror
                <button type="submit" class="km-cta-primary">{{ __('gift_meeting.submit') }}</button>
                <p class="km-help" style="margin:.7rem 0 0;">{{ __('gift_meeting.privacy') }}</p>
            </form>
        @endif

        @if ($mine->isNotEmpty())
            <p class="km-section-title" style="margin-top:1.8rem;">{{ __('gift_meeting.mine_section') }}</p>
            <div style="display:grid;gap:1rem;">
                @foreach ($mine as $invite)
                    @php
                        $state = $invite->stateForInviter();
                        $canPresent = $gifts->canPresent($invite);
                        $canWithdraw = \App\Services\KMatch\GiftGuests::canWithdraw($invite);
                    @endphp
                    <article class="km-dark-card km-box">
                        <div style="display:flex;flex-wrap:wrap;gap:.4rem .7rem;align-items:center;justify-content:space-between;">
                            <strong style="color:var(--km-text);overflow-wrap:anywhere;">{{ $invite->guest_name !== '' ? $invite->guest_name . ' · ' . $invite->guest_job : $invite->member?->name }}</strong>
                            <span class="km-badge">{{ __('gift_meeting.state_' . $state) }}</span>
                        </div>
                        <p class="km-muted" style="margin:.5rem 0 0;">{{ __('gift_meeting.help_' . $state, ['member' => $invite->member?->name, 'guest' => $invite->guest_name, 'date' => $invite->expires_at?->translatedFormat('j F')]) }} @if ($canPresent) {{ __('gift_meeting.help_joined_present') }} @endif</p>
                        @if ($canPresent || $canWithdraw || in_array($state, ['joined', 'old'], true))
                            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.8rem;">
                                @if ($canPresent)
                                    <a href="{{ route('kmatch.introductions', ['prima' => $invite->guest_user_id, 'seconda' => $invite->member_id]) }}#vi-presento" class="km-cta-primary">{{ __('gift_meeting.present') }}</a>
                                @endif
                                <form method="POST" action="{{ route('gift-meetings.destroy', $invite) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="km-cta-secondary">{{ __(in_array($state, ['waiting', 'sent'], true) ? 'gift_meeting.withdraw_invite' : 'gift_meeting.delete') }}</button>
                                </form>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>

    <script>
        document.querySelectorAll('[data-gift-confirm]').forEach(function (button) {
            button.addEventListener('click', function (e) { if (!confirm(button.dataset.giftConfirm)) e.preventDefault(); });
        });
    </script>
</x-app-layout>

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

        @if ($members->isEmpty())
            <div class="km-dark-card km-box">
                <p style="margin:0 0 .9rem;">{{ __('gift_meeting.no_members') }}</p>
                <a href="{{ route('my.invites') }}" class="km-cta-secondary">{{ __('gift_meeting.plain_invite') }}</a>
            </div>
        @else
            <form method="POST" action="{{ route('gift-meetings.store') }}" class="km-dark-card km-box">
                @csrf
                <h2>{{ __('gift_meeting.new_title') }}</h2>
                <div style="display:grid;gap:.2rem 1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));">
                    <div class="km-form-row">
                        <label for="gm-guest">{{ __('gift_meeting.guest_name') }}</label>
                        <input id="gm-guest" type="text" name="guest_name" maxlength="40" required autocomplete="off" class="km-dark-input" style="font-size:16px;" value="{{ old('guest_name') }}">
                        @error('guest_name') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @enderror
                    </div>
                    <div class="km-form-row">
                        <label for="gm-job">{{ __('gift_meeting.guest_job') }}</label>
                        <input id="gm-job" type="text" name="guest_job" maxlength="100" required autocomplete="off" class="km-dark-input" style="font-size:16px;" placeholder="{{ __('gift_meeting.guest_job_ph') }}" value="{{ old('guest_job') }}">
                        @error('guest_job') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @enderror
                    </div>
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
                <div class="km-form-row">
                    <label for="gm-reason">{{ __('gift_meeting.reason') }}</label>
                    <textarea id="gm-reason" name="reason" rows="2" minlength="10" maxlength="300" required class="km-dark-input" style="font-size:16px;" placeholder="{{ __('gift_meeting.reason_ph') }}">{{ old('reason') }}</textarea>
                    @error('reason') <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="km-cta-primary">{{ __('gift_meeting.submit') }}</button>
                <p class="km-help" style="margin:.7rem 0 0;">{{ __('gift_meeting.privacy') }}</p>
            </form>
        @endif

        @if ($mine->isNotEmpty())
            <p class="km-section-title" style="margin-top:1.8rem;">{{ __('gift_meeting.mine_section') }}</p>
            <div style="display:grid;gap:1rem;">
                @foreach ($mine as $invite)
                    @php
                        $state = $invite->joined_at ? 'joined' : $invite->stateForInviter();
                        $text = $state === 'joined' ? '' : $gifts->message($invite);
                    @endphp
                    <article class="km-dark-card km-box">
                        <div style="display:flex;flex-wrap:wrap;gap:.4rem .7rem;align-items:center;justify-content:space-between;">
                            <strong style="color:var(--km-text);overflow-wrap:anywhere;">{{ $invite->guest_name }} · {{ $invite->guest_job }}</strong>
                            <span class="km-badge">{{ __('gift_meeting.state_' . $state) }}</span>
                        </div>
                        <p class="km-muted" style="margin:.5rem 0 .8rem;">{{ __('gift_meeting.help_' . $state, ['member' => $invite->member?->name, 'guest' => $invite->guest_name]) }}</p>
                        @if ($text)
                            <div class="km-form-row">
                                <label for="gm-text-{{ $invite->id }}">{{ __('gift_meeting.message_label') }}</label>
                                <textarea id="gm-text-{{ $invite->id }}" rows="7" class="km-dark-input" style="font-size:16px;" data-gift-text>{{ $text }}</textarea>
                            </div>
                        @endif
                        <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                            @if ($text)
                                <button type="button" class="km-cta-primary" data-gift-copy data-done="{{ __('gift_meeting.copied') }}">{{ __('gift_meeting.copy') }}</button>
                                <a href="https://wa.me/?text={{ rawurlencode($text) }}" target="_blank" rel="noopener" class="km-cta-secondary" data-gift-wa>{{ __('gift_meeting.whatsapp') }}</a>
                            @elseif ($gifts->canPresent($invite))
                                <a href="{{ route('kmatch.introductions', ['prima' => $invite->guest_user_id, 'seconda' => $invite->member_id]) }}#vi-presento" class="km-cta-primary">{{ __('gift_meeting.present') }}</a>
                            @endif
                            <form method="POST" action="{{ route('gift-meetings.destroy', $invite) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="km-cta-secondary">{{ __('gift_meeting.delete') }}</button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>

    <script>
        document.querySelectorAll('[data-gift-text]').forEach(function (text) {
            var card = text.closest('article'), copy = card.querySelector('[data-gift-copy]'), wa = card.querySelector('[data-gift-wa]'), label = copy.textContent;
            text.addEventListener('input', function () { wa.href = 'https://wa.me/?text=' + encodeURIComponent(text.value); });
            copy.addEventListener('click', function () {
                var done = function () { copy.textContent = copy.dataset.done; setTimeout(function () { copy.textContent = label; }, 2500); };
                var old = function () { text.select(); if (document.execCommand('copy')) done(); };
                navigator.clipboard ? navigator.clipboard.writeText(text.value).then(done, old) : old();
            });
        });
    </script>
</x-app-layout>

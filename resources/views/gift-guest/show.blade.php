{{-- Pagina personale di chi è stato invitato da un membro a conoscerne un altro ("Regala un incontro") --}}
<x-guest-layout>
    @include('gift-guest._style')
    @php
        $member = $gift->member;
        $profile = $member?->memberProfile;
        $first = \Illuminate\Support\Str::before(trim((string) $member?->name), ' ');
        $photo = $profile?->displayImageUrl();
        $about = collect([$profile?->professions->first()?->name ?? $profile?->profession_other, $profile?->city?->name])->filter()->join(' · ');
        $bio = trim(strip_tags((string) ($profile?->short_bio ?: $profile?->bio)));
        $bio = str_starts_with($bio, 'Nuovo utente della') ? '' : $bio; // testo messo dal sito alla registrazione
        $when = $gift->meeting_at?->translatedFormat('l j F Y, H:i');
        $formOpen = $errors->has('times') || $errors->has('times.*');
    @endphp
    <div class="eg gg">
        <span class="eg-eyebrow">{{ __('gift_guest.hello', ['name' => $gift->firstName()]) }}</span>
        <h1>{{ __('gift_guest.title', ['name' => $gift->user?->name, 'member' => $member?->name]) }}</h1>

        @foreach (['success' => 'eg-ok', 'error' => 'eg-err'] as $type => $class)
            @if (session($type)) <div class="{{ $class }}" role="status">{{ session($type) }}</div> @endif
        @endforeach

        <div class="gg-person">
            @if ($photo)
                <img src="{{ $photo }}" alt="" class="gg-photo">
            @else
                <span class="gg-photo" aria-hidden="true">{{ mb_strtoupper(mb_substr($first, 0, 1)) }}</span>
            @endif
            <div style="min-width:0;">
                <div class="gg-name">{{ $member?->name }}</div>
                <div class="eg-small" style="font-size:.92rem;">{{ $about }}</div>
            </div>
        </div>
        @if ($bio)
            <div class="eg-text">{{ \Illuminate\Support\Str::limit($bio, 600) }}</div>
        @endif
        <div class="eg-text" style="margin-top:.9rem;"><strong>{{ __('gift_guest.why', ['name' => \Illuminate\Support\Str::before(trim((string) $gift->user?->name), ' ')]) }}</strong> “{{ $gift->reason }}”</div>

        {{-- 1. L'incontro --}}
        <div class="eg-box">
            @if ($gift->meeting_at)
                <h2>{{ $gift->hasUpcomingMeeting() ? __('gift_guest.meeting_title') : __('gift_guest.meeting_past') }}</h2>
                <div class="eg-ok" style="margin-top:.8rem;">
                    <strong>🗓 {{ ucfirst($when) }}</strong>
                    @if ($gift->hasUpcomingMeeting())
                        <div style="margin-top:.35rem;font-size:.92rem;">{{ __('gift_guest.meeting_video') }}</div>
                    @endif
                </div>
                @if ($gift->hasUpcomingMeeting())
                    <form method="POST" action="{{ route('gift-guest.cancel', $gift->token) }}" style="margin-top:.7rem;">
                        @csrf
                        <button type="submit" class="gg-link">{{ __('gift_guest.cancel') }}</button>
                    </form>
                @endif
            @elseif ($proposals->isNotEmpty())
                <h2>{{ __('gift_guest.proposed_title', ['member' => $first]) }}</h2>
                <div class="eg-ok" style="margin-top:.8rem;">
                    @foreach ($proposals as $at)
                        <div>🗓 {{ ucfirst($at->translatedFormat('l j F, H:i')) }}</div>
                    @endforeach
                </div>
                <div class="eg-small" style="margin-top:.6rem;">{{ __('gift_guest.proposed_help') }}</div>
            @endif

            @if ($canSchedule)
                @if ($slots->isNotEmpty())
                    @if ($gift->meeting_at) <details @if ($errors->has('slot_pick')) open @endif><summary>{{ __('gift_guest.move') }}</summary> @endif
                    <form method="POST" action="{{ route('gift-guest.book', $gift->token) }}">
                        @csrf
                        @if (! $gift->meeting_at)
                            <h2 @if ($proposals->isNotEmpty()) style="margin-top:1.4rem;" @endif>{{ __('gift_guest.choose_title') }}</h2>
                            <div class="eg-small" style="margin-top:.3rem;">{{ __('gift_guest.choose_help') }}</div>
                        @endif
                        <div class="gg-slots">
                            @foreach ($slots->take(12) as $slot)
                                @include('gift-guest._slot')
                            @endforeach
                        </div>
                        @if ($slots->count() > 12)
                            <details>
                                <summary>{{ __('gift_guest.more_slots') }}</summary>
                                <div class="gg-slots">
                                    @foreach ($slots->skip(12) as $slot)
                                        @include('gift-guest._slot')
                                    @endforeach
                                </div>
                            </details>
                        @endif
                        @error('slot_pick') <div class="eg-err" role="alert">{{ $message }}</div> @enderror
                        <div class="eg-field">
                            <label for="gg-note">{{ __('gift_guest.note', ['member' => $first]) }}</label>
                            <textarea id="gg-note" name="note" rows="2" maxlength="500">{{ old('note', $gift->note) }}</textarea>
                            @if (! $formOpen) @error('note') <div class="eg-err" role="alert">{{ $message }}</div> @enderror @endif
                        </div>
                        <button type="submit" class="eg-btn">{{ $gift->meeting_at ? __('gift_guest.move_cta') : __('gift_guest.book_cta') }}</button>
                    </form>
                    @if ($gift->meeting_at) </details> @endif
                @endif

                @if (! $gift->meeting_at)
                    <details @if ($slots->isEmpty() && $proposals->isEmpty() || $formOpen) open @endif>
                        <summary>{{ $slots->isEmpty() ? __('gift_guest.propose_title', ['member' => $first]) : __('gift_guest.propose_other') }}</summary>
                        <form method="POST" action="{{ route('gift-guest.propose', $gift->token) }}">
                            @csrf
                            <div class="eg-small" style="margin-top:.5rem;">{{ __('gift_guest.propose_help', ['member' => $first]) }}</div>
                            @foreach ([1, 2, 3] as $n)
                                <div class="eg-field">
                                    <label for="gg-time-{{ $n }}">{{ __('gift_guest.time_' . $n) }}</label>
                                    <input id="gg-time-{{ $n }}" type="datetime-local" name="times[]" @required($n === 1) value="{{ old('times.' . ($n - 1)) }}"
                                           min="{{ now()->addHours(3)->format('Y-m-d\TH:00') }}" max="{{ $gift->expires_at->format('Y-m-d\TH:i') }}">
                                </div>
                            @endforeach
                            @if ($formOpen) <div class="eg-err" role="alert">{{ $errors->first('times') ?: $errors->first('times.*') }}</div> @endif
                            <div class="eg-field">
                                <label for="gg-note-2">{{ __('gift_guest.note', ['member' => $first]) }}</label>
                                <textarea id="gg-note-2" name="note" rows="2" maxlength="500">{{ old('note', $gift->note) }}</textarea>
                            </div>
                            <button type="submit" class="eg-btn">{{ __('gift_guest.propose_cta') }}</button>
                        </form>
                    </details>
                @endif
            @endif
        </div>

        {{-- 2. L'iscrizione --}}
        <div class="eg-box">
            <h2>{{ __('gift_guest.register_title') }}</h2>
            <div class="eg-text" style="margin-top:.4rem;">{{ $gift->hasUpcomingMeeting() ? __('gift_guest.register_text_meeting') : __('gift_guest.register_text') }}</div>
            <a href="{{ route('register', ['regalo' => $gift->token]) }}" class="eg-btn eg-btn-plain">{{ __('gift_guest.register_cta') }}</a>
        </div>

        <div class="eg-box">
            <div class="eg-small">{{ __('gift_guest.until', ['date' => $gift->closesAt()->translatedFormat('j F Y')]) }}
                <a href="{{ route('page.show', ['slug' => 'privacy']) }}" style="text-decoration:underline;">Privacy Policy</a></div>
            <div style="display:flex;flex-wrap:wrap;gap:.2rem 1.3rem;margin-top:.5rem;">
                <form method="POST" action="{{ route('gift-guest.decline', $gift->token) }}" data-gg-confirm="{{ __('gift_guest.decline_sure') }}">
                    @csrf
                    <button type="submit" class="gg-link">{{ __('gift_guest.decline') }}</button>
                </form>
                <a href="{{ route('gift-guest.stop', $gift->token) }}" class="gg-link">{{ __('gift_guest.stop_link') }}</a>
            </div>
        </div>
    </div>
    <script>
        document.querySelectorAll('[data-gg-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (e) { if (!confirm(form.dataset.ggConfirm)) e.preventDefault(); });
        });
    </script>
</x-guest-layout>

<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <style>
        .kint-list { display:grid; gap:1rem; }
        .kint-people { display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; }
        .kint-arrow { color:#9ad84a; font-weight:700; }
    </style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>

        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_intro.title') }}</h1>
            <p>{{ __('kmatch_intro.intro') }}</p>
        </div>

        {{-- "Vi presento" in attesa della mia risposta --}}
        @if ($offers->isNotEmpty())
            <p class="km-section-title">{{ __('kmatch_intro.offers_section') }}</p>
            <div class="kint-list" style="margin-bottom:1.6rem;">
                @foreach ($offers as $intro)
                    @php
                        $person = $intro->otherFor(auth()->id());
                        $profile = $person?->memberProfile;
                        $about = collect([$profile?->professions->first()?->name, $profile?->company_name, $profile?->city?->name])->filter()->join(' · ');
                    @endphp
                    <div class="km-dark-card km-box" style="border:1px solid rgba(139,197,63,.45);">
                        <div class="kint-people">
                            @include('kmatch._avatar', ['user' => $person])
                            <div>
                                <strong style="color:var(--km-text);">{{ $person?->name }}</strong>
                                <div class="km-muted" style="font-size:.88rem;">{{ $about }}</div>
                            </div>
                        </div>
                        <p style="margin:.7rem 0 .3rem;">{{ __('kmatch_intro.offer_line', ['introducer' => $intro->introducer?->name, 'other' => $person?->name]) }}</p>
                        <p class="km-muted" style="font-style:italic;">“{{ $intro->introducer_note }}”</p>
                        <form method="POST" action="{{ route('kmatch.presentations.answer', $intro) }}" style="display:flex;gap:.5rem;flex-wrap:wrap;">
                            @csrf
                            <button type="submit" name="action" value="accept" class="km-cta-primary">{{ __('kmatch_intro.offer_yes') }}</button>
                            <button type="submit" name="action" value="decline" class="km-cta-secondary">{{ __('kmatch_intro.offer_no') }}</button>
                            @if ($person?->memberOnepage?->slug)
                                <a href="{{ route('members.show', $person->memberOnepage->slug) }}" class="km-cta-secondary">{{ __('kmatch.profile_link') }}</a>
                            @endif
                        </form>
                        <p class="km-help" style="margin:.6rem 0 0;">{{ __('kmatch_intro.offer_private') }} @if ($tellsOutcome){{ __('kmatch_intro.outcome_disclosure') }}@endif</p>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- "Vi presento": presento due persone che conosco --}}
        @if ($canPresent)
            <p class="km-section-title">{{ __('kmatch_intro.present_section') }}</p>
            @if ($candidates->count() < 2)
                <p class="km-muted" style="margin-bottom:1.6rem;">{{ __('kmatch_intro.present_empty') }}</p>
            @else
                <form method="POST" action="{{ route('kmatch.presentations.offer') }}" id="vi-presento" class="km-dark-card km-box" style="margin-bottom:1.6rem;">
                    @csrf
                    <p class="km-muted" style="margin-top:0;">{{ __('kmatch_intro.offer_help') }}</p>
                    <div style="display:grid;gap:.6rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));">
                        @foreach (['first_id' => 'present_first', 'second_id' => 'present_second'] as $field => $label)
                            <div class="km-form-row">
                                <label for="kint-{{ $field }}">{{ __('kmatch_intro.' . $label) }}</label>
                                <select id="kint-{{ $field }}" name="{{ $field }}" required class="km-dark-input">
                                    <option value="">{{ __('kmatch_intro.offer_choose') }}</option>
                                    @foreach ($candidates as $person)
                                        <option value="{{ $person->id }}" @selected((int) old($field, request()->integer($field === 'first_id' ? 'prima' : 'seconda')) === $person->id)>{{ $person->name }}{{ ($job = $person->memberProfile?->professions->first()?->name) ? ' · ' . $job : '' }}</option>
                                    @endforeach
                                </select>
                                @error($field) <p class="km-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                    <div class="km-form-row">
                        <label for="kint-note">{{ __('kmatch_intro.offer_note') }}</label>
                        <textarea id="kint-note" name="note" rows="2" minlength="10" maxlength="300" required class="km-dark-input" placeholder="{{ __('kmatch_intro.note_placeholder') }}">{{ old('note') }}</textarea>
                        @error('note') <p class="km-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="km-cta-primary">{{ __('kmatch_intro.offer_submit') }}</button>
                </form>
            @endif
        @endif

        <p class="km-section-title">{{ __('kmatch_intro.todo_section') }}</p>
        @if ($toDo->isEmpty())
            <p class="km-muted">{{ __('kmatch_intro.todo_empty') }}</p>
        @else
            <div class="kint-list">
                @foreach ($toDo as $intro)
                    <div class="km-dark-card km-box">
                        <div class="kint-people">
                            @include('kmatch._avatar', ['user' => $intro->requester])
                            <strong style="color:var(--km-text);">{{ $intro->requester?->name }}</strong>
                            <span class="kint-arrow">→</span>
                            @include('kmatch._avatar', ['user' => $intro->target])
                            <strong style="color:var(--km-text);">{{ $intro->target?->name }}</strong>
                        </div>
                        <p style="margin:.6rem 0;">{{ __('kmatch_intro.todo_line', ['requester' => $intro->requester?->name, 'target' => $intro->target?->name]) }}</p>
                        @if ($intro->message)
                            <p class="km-muted" style="font-style:italic;">“{{ $intro->message }}”</p>
                        @endif
                        <form method="POST" action="{{ route('kmatch.introductions.respond', $intro) }}">
                            @csrf
                            <div class="km-form-row">
                                <label for="note-{{ $intro->id }}">{{ __('kmatch_intro.note_label', ['target' => explode(' ', trim((string) $intro->target?->name))[0]]) }}</label>
                                <textarea id="note-{{ $intro->id }}" name="note" rows="2" maxlength="300" class="km-dark-input" placeholder="{{ __('kmatch_intro.note_placeholder') }}"></textarea>
                            </div>
                            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                                <button type="submit" name="action" value="accept" class="km-cta-primary">{{ __('kmatch_intro.accept') }}</button>
                                <button type="submit" name="action" value="decline" class="km-cta-secondary">{{ __('kmatch_intro.decline') }}</button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        <p class="km-section-title" style="margin-top:1.6rem;">{{ __('kmatch_intro.sent_section') }}</p>
        @if ($sent->isEmpty())
            <p class="km-muted">{{ __('kmatch_intro.sent_empty') }}</p>
        @else
            <div class="km-dark-card km-box">
                <ul style="margin:0;padding:0;list-style:none;display:grid;gap:.6rem;">
                    @foreach ($sent as $intro)
                        <li>{{ __('kmatch_intro.sent_line', ['introducer' => $intro->introducer?->name, 'target' => $intro->target?->name]) }}
                            · <span class="km-badge">{{ __('kmatch_intro.status_' . $intro->status) }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($done->isNotEmpty())
            <p class="km-section-title" style="margin-top:1.6rem;">{{ __('kmatch_intro.done_section') }}</p>
            @if ($tellsOutcome)<p class="km-muted" style="margin:0 0 .8rem;">{{ __('kmatch_intro.outcome_help') }}</p>@endif
            <div class="km-dark-card km-box">
                <ul style="margin:0;padding:0;list-style:none;display:grid;gap:.6rem;">
                    @foreach ($done as $intro)
                        <li>{{ $intro->requester?->name }} → {{ $intro->target?->name }} · <span class="km-badge">{{ __('kmatch_intro.status_' . $intro->status) }}</span>
                            @if ($outcomes[$intro->id]['met'] ?? null)<span class="km-badge" style="border-color:rgba(139,197,63,.6);color:#b5e27a;">✓ {{ __('kmatch_intro.outcome_met') }}</span>@endif
                            @if ($outcomes[$intro->id]['referral'] ?? null)<span class="km-badge" style="border-color:rgba(251,191,36,.6);color:#fcd34d;">★ {{ __('kmatch_intro.outcome_referral') }}</span>@endif</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-app-layout>

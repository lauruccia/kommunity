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
            <div class="km-dark-card km-box">
                <ul style="margin:0;padding:0;list-style:none;display:grid;gap:.6rem;">
                    @foreach ($done as $intro)
                        <li>{{ $intro->requester?->name }} → {{ $intro->target?->name }} · <span class="km-badge">{{ __('kmatch_intro.status_' . $intro->status) }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-app-layout>

<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_rhythm.title') }}</h1>
            <p>{{ $paused ? __('kmatch_network.pause_on', ['date' => $paused->translatedFormat('j F')]) : __('kmatch_rhythm.now', ['rhythm' => \App\Services\KMatch\MatchRhythm::label($current)]) }}</p>
        </div>

        @unless ($enabled)
            <p class="km-dark-card km-box" style="margin-bottom:1.2rem;">{{ __('kmatch_rhythm.disabled') }} <a href="{{ route('profile.notifications.edit') }}" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch.prefs_link') }}</a></p>
        @endunless

        <div style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));align-items:start;">
            {{-- Prima la scelta fatta nell'email --}}
            <section class="km-dark-card km-box" style="order:{{ $choice === 'more' ? 1 : 2 }};{{ $choice === 'more' ? 'border:1px solid rgba(139,197,63,.55);' : '' }}">
                <h2>{{ __('kmatch_rhythm.more') }}</h2>
                @if ($faster)
                    <p class="km-muted" style="margin-top:0;">{{ __('kmatch_rhythm.more_text', ['rhythm' => \App\Services\KMatch\MatchRhythm::label($faster)]) }}</p>
                    <form method="POST" action="{{ route('kmatch.rhythm.update') }}">
                        @csrf
                        <button type="submit" name="action" value="more" class="{{ $choice === 'more' ? 'km-cta-primary' : 'km-cta-secondary' }}">{{ __('kmatch_rhythm.more_confirm') }}</button>
                    </form>
                @else
                    <p style="margin-top:0;">{{ __('kmatch_rhythm.at_max') }}</p>
                    <a href="{{ route('kmatch.discover') }}" class="km-cta-secondary">{{ __('kmatch_discover.cta') }}</a>
                @endif
            </section>

            <section class="km-dark-card km-box" style="order:{{ $choice === 'pause' ? 1 : 2 }};{{ $choice === 'pause' ? 'border:1px solid rgba(139,197,63,.55);' : '' }}">
                <h2>{{ __('kmatch_rhythm.pause') }}</h2>
                <form method="POST" action="{{ route('kmatch.rhythm.update') }}">
                    @csrf
                    @if ($paused)
                        <p class="km-muted" style="margin-top:0;">{{ __('kmatch_network.pause_on', ['date' => $paused->translatedFormat('j F')]) }}</p>
                        <button type="submit" name="action" value="resume" class="km-cta-primary">{{ __('kmatch_network.pause_resume') }}</button>
                    @else
                        <p class="km-muted" style="margin-top:0;">{{ __('kmatch_rhythm.pause_text') }}</p>
                        <div class="km-form-row">
                            <label for="kr-weeks">{{ __('kmatch_network.pause_for') }}</label>
                            <select id="kr-weeks" name="weeks" class="km-dark-input" style="font-size:16px;">
                                @foreach ($weeks as $w)<option value="{{ $w }}" @selected($w === 2)>{{ trans_choice('kmatch_network.pause_weeks', $w, ['n' => $w]) }}</option>@endforeach
                            </select>
                        </div>
                        <button type="submit" name="action" value="pause" class="{{ $choice === 'pause' ? 'km-cta-primary' : 'km-cta-secondary' }}">{{ __('kmatch_network.pause_submit') }}</button>
                    @endif
                </form>
            </section>
        </div>
    </div>
</x-app-layout>

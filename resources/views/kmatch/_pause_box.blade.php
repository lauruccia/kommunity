{{-- "In ferie o troppi match?": pausa e frequenza in un clic --}}
@php($pausedUntil = $profile->match_paused_until && $profile->match_paused_until->gte(today()) ? $profile->match_paused_until : null)
<details class="km-dark-card km-box" style="margin-bottom:1.2rem;" @if ($pausedUntil) open @endif>
    <summary style="cursor:pointer;font-weight:700;color:var(--km-text);">{{ $pausedUntil ? __('kmatch_network.pause_on', ['date' => $pausedUntil->translatedFormat('j F')]) : __('kmatch_network.pause_title') }}</summary>
    @if ($pausedUntil)
        <form method="POST" action="{{ route('kmatch.pause') }}" style="margin-top:.8rem;">
            @csrf
            <button type="submit" name="action" value="resume" class="km-cta-primary">{{ __('kmatch_network.pause_resume') }}</button>
        </form>
    @else
        <p class="km-muted" style="margin:.6rem 0 .8rem;">{{ __('kmatch_network.pause_help') }}</p>
        <div style="display:flex;flex-wrap:wrap;gap:1rem 1.6rem;">
            <form method="POST" action="{{ route('kmatch.pause') }}" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:end;">
                @csrf
                <input type="hidden" name="action" value="pause">
                <div class="km-form-row" style="margin:0;">
                    <label for="km-pause-weeks">{{ __('kmatch_network.pause_for') }}</label>
                    <select id="km-pause-weeks" name="weeks" class="km-dark-input">
                        @foreach ([1, 2, 4, 8] as $w)<option value="{{ $w }}" @selected($w === 2)>{{ trans_choice('kmatch_network.pause_weeks', $w, ['n' => $w]) }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="km-cta-secondary">{{ __('kmatch_network.pause_submit') }}</button>
            </form>
            <form method="POST" action="{{ route('kmatch.pause') }}" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:end;">
                @csrf
                <input type="hidden" name="action" value="frequency">
                <div class="km-form-row" style="margin:0;">
                    <label for="km-pause-frequency">{{ __('email_prefs.kmatch_frequency') }}</label>
                    <select id="km-pause-frequency" name="frequency" class="km-dark-input">
                        @foreach (array_keys(\App\Services\KMatch\KMatchService::FREQUENCY_DAYS) as $freq)<option value="{{ $freq }}" @selected(($profile->match_frequency ?? 'weekly') === $freq)>{{ __('email_prefs.freq_' . $freq) }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="km-cta-secondary">{{ __('kmatch_network.pause_change') }}</button>
            </form>
        </div>
    @endif
</details>

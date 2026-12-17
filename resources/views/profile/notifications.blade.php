<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @php $prefs = $user->email_preferences ?? []; @endphp

    <div class="km-shell km-page" style="max-width:820px;">
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('email_prefs.page_eyebrow') }}</p>
            <h1>{{ __('email_prefs.page_title') }}</h1>
            <p>{{ __('email_prefs.page_intro') }}</p>
        </div>

        <form method="POST" action="{{ route('profile.notifications.update') }}" style="display:grid;gap:1rem;">
            @csrf
            @method('PATCH')

            <section class="km-dark-card km-box">
                <h2>{{ __('email_prefs.section_email') }}</h2>
                @foreach ($categories as $category)
                    <label class="km-toggle-row">
                        <input type="hidden" name="email[{{ $category }}]" value="0">
                        <input type="checkbox" name="email[{{ $category }}]" value="1" @checked(! array_key_exists($category, $prefs) || $prefs[$category])>
                        <div>
                            <strong>{{ __('email_prefs.cat_' . $category) }}</strong>
                            <span>{{ __('email_prefs.cat_' . $category . '_help') }}</span>
                        </div>
                    </label>
                @endforeach
            </section>

            @if ($profile)
                <section class="km-dark-card km-box">
                    <h2>{{ __('email_prefs.section_kmatch') }}</h2>
                    <p>{{ __('email_prefs.kmatch_intro') }}</p>
                    <label class="km-toggle-row">
                        <input type="hidden" name="match_enabled" value="0">
                        <input type="checkbox" name="match_enabled" value="1" @checked($profile->match_enabled ?? true)>
                        <div><strong>{{ __('email_prefs.kmatch_enabled') }}</strong></div>
                    </label>
                    <div class="km-form-row" style="margin-top:.8rem;">
                        <label for="match_frequency">{{ __('email_prefs.kmatch_frequency') }}</label>
                        <select id="match_frequency" name="match_frequency" class="km-dark-input">
                            @foreach (['weekly', 'biweekly', 'monthly'] as $freq)
                                <option value="{{ $freq }}" @selected(($profile->match_frequency ?? 'weekly') === $freq)>{{ __('email_prefs.freq_' . $freq) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="km-form-row">
                        <label for="match_per_week">{{ __('email_prefs.kmatch_per_week') }}</label>
                        <select id="match_per_week" name="match_per_week" class="km-dark-input">
                            @for ($n = 1; $n <= \App\Services\KMatch\KMatchService::MAX_PER_WEEK; $n++)
                                <option value="{{ $n }}" @selected((int) ($profile->match_per_week ?? 1) === $n)>{{ trans_choice('email_prefs.kmatch_per_week_n', $n, ['n' => $n]) }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="km-form-row">
                        <label for="match_paused_until">{{ __('email_prefs.kmatch_pause') }}</label>
                        <input id="match_paused_until" type="date" name="match_paused_until" class="km-dark-input" min="{{ now()->toDateString() }}" value="{{ old('match_paused_until', optional($profile->match_paused_until)->toDateString()) }}">
                        <span class="km-help">
                            @if ($profile->match_paused_until && $profile->match_paused_until->gte(today()))
                                {{ __('email_prefs.kmatch_paused_until', ['date' => $profile->match_paused_until->translatedFormat('j F Y')]) }}
                            @else
                                {{ __('email_prefs.kmatch_pause_help') }}
                            @endif
                        </span>
                    </div>
                    @if (\App\Services\KMatch\KMatchTables::enabled())
                        <label class="km-toggle-row">
                            <input type="hidden" name="match_tables" value="0">
                            <input type="checkbox" name="match_tables" value="1" @checked($profile->match_tables ?? true)>
                            <div><strong>{{ __('kmatch_extra.pref_tables') }}</strong><span>{{ __('kmatch_extra.pref_tables_help') }}</span></div>
                        </label>
                    @endif
                    <div class="km-form-row">
                        <label for="match_scope">{{ __('email_prefs.kmatch_scope') }}</label>
                        <select id="match_scope" name="match_scope" class="km-dark-input">
                            @foreach (['italy', 'region', 'planet'] as $scope)
                                <option value="{{ $scope }}" @selected(($profile->match_scope ?? 'italy') === $scope)>{{ __('email_prefs.scope_' . $scope) }}</option>
                            @endforeach
                        </select>
                    </div>
                </section>
            @endif

            <div><button type="submit" class="km-cta-primary">{{ __('email_prefs.save') }}</button></div>
        </form>
    </div>
</x-app-layout>

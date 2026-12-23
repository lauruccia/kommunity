<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('quick_setup.eyebrow') }}</p>
            <h1>{{ trans_choice('quick_setup.title', count($missing), ['n' => count($missing)]) }}</h1>
            <p>{{ __('quick_setup.intro') }}</p>
        </div>

        <form method="POST" action="{{ route('kmatch.quick-setup.update') }}">
            @csrf
            @error('empty') <p class="km-help" role="alert" style="color:#fca5a5;font-weight:700;margin-bottom:.8rem;">{{ $message }}</p> @enderror

            @foreach ($lists as $field => $options)
                @include('kmatch._picker', [
                    'counts'      => false,
                    'selected'    => array_map('intval', old($field, [])),
                    'title'       => (count($missing) > 1 ? $loop->iteration . '. ' : '') . __('quick_setup.' . $field . '_title'),
                    'help'        => __('quick_setup.pick', ['max' => $max]),
                    'placeholder' => __('quick_setup.' . $field . '_search'),
                ])
            @endforeach

            @if (in_array(\App\Services\KMatch\QuickSetup::TIMES, $missing, true))
                <section class="km-dark-card km-box ki-box" id="qs-times" data-hours="{{ $maxHours }}" aria-labelledby="qs-times-title">
                    <h2 id="qs-times-title">{{ count($missing) > 1 ? count($missing) . '. ' : '' }}{{ __('quick_setup.times_title') }}</h2>
                    <p class="km-muted" style="margin:0 0 .9rem;">{{ __('quick_setup.times_help') }}</p>
                    @foreach (['days', 'hours'] as $field)
                        @error($field) <p class="km-help" role="alert" style="color:#fca5a5;">{{ $message }}</p> @enderror
                    @endforeach

                    <div role="group" aria-labelledby="qs-days">
                        <strong id="qs-days" class="km-help">{{ __('quick_setup.days_label') }}</strong>
                        <div class="ki-chips" style="margin:.4rem 0 1rem;">
                            @foreach (__('oto.weekdays') as $n => $day)
                                <label class="ki-chip"><input type="checkbox" name="days[]" value="{{ $n }}" @checked(in_array((string) $n, old('days', []), false))><span>{{ $day }}</span></label>
                            @endforeach
                        </div>
                    </div>
                    <div role="group" aria-labelledby="qs-hours">
                        <strong id="qs-hours" class="km-help">{{ __('quick_setup.hours_label', ['max' => $maxHours]) }}</strong>
                        <div class="ki-chips" style="margin:.4rem 0 1rem;">
                            @foreach (\App\Services\KMatch\QuickSetup::HOURS as $hour)
                                <label class="ki-chip"><input type="checkbox" name="hours[]" value="{{ $hour }}" @checked(in_array($hour, old('hours', []), true))><span>{{ $hour }}</span></label>
                            @endforeach
                        </div>
                    </div>
                    <div role="group" aria-labelledby="qs-mode">
                        <strong id="qs-mode" class="km-help">{{ __('quick_setup.mode_label') }}</strong>
                        <div class="ki-chips" style="margin:.4rem 0 0;">
                            @foreach (['online', 'in_person'] as $mode)
                                <label class="ki-chip"><input type="radio" name="meeting_mode" value="{{ $mode }}" @checked(old('meeting_mode', 'online') === $mode)><span>{{ __('quick_setup.mode_' . $mode) }}</span></label>
                            @endforeach
                        </div>
                    </div>
                    <div data-location style="margin-top:1rem;">
                        <label for="qs-location" class="km-help">{{ __('quick_setup.location_label') }}</label>
                        <input id="qs-location" type="text" name="location" maxlength="255" class="km-dark-input" style="font-size:16px;" value="{{ old('location') }}">
                    </div>
                    <p class="km-muted" data-preview hidden style="margin:1rem 0 0;">{{ __('quick_setup.preview') }} <strong></strong></p>
                </section>
            @endif

            <div style="display:flex;flex-wrap:wrap;gap:.6rem;">
                <button type="submit" class="km-cta-primary">{{ __('quick_setup.submit') }}</button>
                <button type="submit" name="action" value="later" formnovalidate class="km-cta-secondary">{{ __('quick_setup.later') }}</button>
            </div>
        </form>
    </div>

    @include('kmatch._picker_assets')
    <script>
        (function () {
            var box = document.getElementById('qs-times');
            if (!box) return;
            var max = parseInt(box.dataset.hours, 10), preview = box.querySelector('[data-preview]'), place = box.querySelector('[data-location]');
            var all = function (name) { return [].slice.call(box.querySelectorAll('input[name="' + name + '"]')); };
            var checked = function (name) { return all(name).filter(function (i) { return i.checked; }); };
            var refresh = function () {
                var hours = checked('hours[]').length, total = hours * checked('days[]').length;
                all('hours[]').forEach(function (i) { i.disabled = !i.checked && hours >= max; });
                place.hidden = checked('meeting_mode')[0].value !== 'in_person';
                preview.hidden = !total;
                preview.querySelector('strong').textContent = total;
            };
            box.addEventListener('change', refresh);
            refresh();
        })();
    </script>
</x-app-layout>

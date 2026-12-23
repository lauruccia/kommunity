{{-- Scelta rapida da un elenco: $field, $title, $help, $placeholder, $options, $selected, $max, $suggested, $counts (false = senza "cercato da"). Serve anche kmatch._picker_assets --}}
<fieldset class="km-dark-card km-box ki-box" data-max="{{ $max }}" data-suggested="{{ $suggested }}">
    <h2><legend style="display:contents;">{{ $title }}</legend></h2>
    <p class="km-muted" style="margin:0 0 .7rem;">{{ $help }} <span data-count></span></p>
    <label for="ki-{{ $field }}" class="km-help">{{ __('kmatch_network.intro_search') }}</label>
    <input id="ki-{{ $field }}" type="search" data-search class="km-dark-input" style="font-size:16px;" autocomplete="off" placeholder="{{ $placeholder }}">
    @error($field) <p class="km-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
    <div class="ki-chips">
        @foreach ($options as $option)
            <label class="ki-chip" data-name="{{ mb_strtolower($option['name']) }}">
                <input type="checkbox" name="{{ $field }}[]" value="{{ $option['id'] }}" @checked(in_array($option['id'], $selected, true))>
                <span>{{ $option['name'] }}@if ($option['sought'] && ($counts ?? true)) <small>{{ trans_choice('kmatch_network.intro_sought', $option['sought'], ['n' => $option['sought']]) }}</small>@endif</span>
            </label>
        @endforeach
    </div>
    <p class="km-muted" data-none hidden style="margin:.8rem 0 0;">{{ __('kmatch_network.intro_no_results') }}</p>
</fieldset>

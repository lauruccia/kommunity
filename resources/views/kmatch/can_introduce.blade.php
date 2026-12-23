<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    <style>
        .ki-box { margin-bottom:1.2rem; }
        .ki-chips { display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.8rem; }
        .ki-chip { position:relative; cursor:pointer; }
        .ki-chip[hidden] { display:none; }
        .ki-chip input { position:absolute; opacity:0; pointer-events:none; }
        .ki-chip span { display:inline-flex; gap:.4rem; align-items:center; padding:.5rem .85rem; border-radius:999px; border:1px solid rgba(255,255,255,.2); color:var(--km-text); font-size:.9rem; }
        .ki-chip small { color:var(--km-text-muted); }
        .ki-chip input:checked + span { background:#8bc53f; border-color:#8bc53f; color:#04210f; font-weight:700; }
        .ki-chip input:checked + span small { color:#04210f; }
        .ki-chip input:focus-visible + span { outline:2px solid #fff; outline-offset:2px; }
        .ki-chip input:disabled + span { opacity:.45; cursor:not-allowed; }
    </style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_network.intro_title') }}</h1>
            <p>{{ __('kmatch_network.intro_help') }}</p>
        </div>

        <form method="POST" action="{{ route('kmatch.can-introduce.update') }}">
            @csrf @method('PUT')
            @foreach ($lists as $field => $list)
                @continue($list['options']->isEmpty())
                @php($selected = array_map('intval', old('_token') ? old($field, []) : $list['selected']))
                <fieldset class="km-dark-card km-box ki-box" data-max="{{ $max }}" data-suggested="{{ $suggested }}">
                    <h2><legend style="display:contents;">{{ __('kmatch_network.intro_' . $field) }}</legend></h2>
                    <p class="km-muted" style="margin:0 0 .7rem;">{{ __('kmatch_network.intro_pick', ['max' => $max]) }} <span data-count></span></p>
                    <label for="ki-{{ $field }}" class="km-help">{{ __('kmatch_network.intro_search') }}</label>
                    <input id="ki-{{ $field }}" type="search" data-search class="km-dark-input" style="font-size:16px;" autocomplete="off" placeholder="{{ __('kmatch_network.intro_search_' . $field) }}">
                    @error($field) <p class="km-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
                    <div class="ki-chips">
                        @foreach ($list['options'] as $option)
                            <label class="ki-chip" data-name="{{ mb_strtolower($option['name']) }}">
                                <input type="checkbox" name="{{ $field }}[]" value="{{ $option['id'] }}" @checked(in_array($option['id'], $selected, true))>
                                <span>{{ $option['name'] }}@if ($option['sought']) <small>{{ trans_choice('kmatch_network.intro_sought', $option['sought'], ['n' => $option['sought']]) }}</small>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="km-muted" data-none hidden style="margin:.8rem 0 0;">{{ __('kmatch_network.intro_no_results') }}</p>
                </fieldset>
            @endforeach
            <button type="submit" class="km-cta-primary">{{ __('kmatch_network.intro_save') }}</button>
        </form>
    </div>

    {{-- Senza JavaScript si vede l'elenco completo --}}
    <script>
        document.querySelectorAll('.ki-box').forEach(function (box) {
            var plain = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim(); };
            var chips = [].slice.call(box.querySelectorAll('.ki-chip'));
            var search = box.querySelector('[data-search]'), count = box.querySelector('[data-count]'), none = box.querySelector('[data-none]');
            var max = parseInt(box.dataset.max, 10), suggested = parseInt(box.dataset.suggested, 10);
            var refresh = function () {
                var q = plain(search.value), found = 0, chosen = 0;
                chips.forEach(function (chip) { if (chip.querySelector('input').checked) chosen++; });
                chips.forEach(function (chip, i) {
                    var input = chip.querySelector('input');
                    var hit = q ? plain(chip.dataset.name).indexOf(q) !== -1 && found < 30 : i < suggested;
                    if (hit) found++;
                    chip.hidden = !(hit || input.checked);
                    input.disabled = !input.checked && chosen >= max;
                });
                count.textContent = chosen + '/' + max;
                none.hidden = !(q && found === 0);
            };
            search.addEventListener('input', refresh);
            search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
            box.addEventListener('change', refresh);
            refresh();
        });
    </script>
</x-app-layout>

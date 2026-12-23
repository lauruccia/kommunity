<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <style>
        .pe-wrap { max-width:36rem; margin-inline:auto; }
        .pe-card { padding:1.4rem; display:grid; gap:1.4rem; }
        .pe-field > label { display:block; font-weight:700; margin-bottom:.45rem; color:var(--km-text); }
        /* 16px: sotto questa misura iPhone ingrandisce la pagina quando si tocca il campo */
        .pe-field input { width:100%; font-size:16px; padding:.75rem .9rem; border-radius:12px; border:1px solid rgba(255,255,255,.2); background:rgba(255,255,255,.08); color:#fff; }
        .pe-field input::placeholder { color:rgba(255,255,255,.5); }
        .pe-field input:focus { outline:2px solid #8bc53f; outline-offset:1px; border-color:transparent; box-shadow:none; }
        .pe-field input[aria-invalid="true"] { border-color:#f87171; }
        .pe-help { margin:.45rem 0 0; font-size:.85rem; line-height:1.45; color:var(--km-text-muted); }
        .pe-error { margin:.45rem 0 0; font-size:.88rem; color:#fca5a5; font-weight:600; }
        .pe-combo { position:relative; }
        .pe-list { position:absolute; z-index:40; left:0; right:0; top:calc(100% + 4px); max-height:16rem; overflow-y:auto; margin:0; padding:.3rem; list-style:none; border-radius:12px; background:#fff; color:#1c1917; box-shadow:0 18px 45px rgba(0,0,0,.4); }
        .pe-list[hidden] { display:none; }
        .pe-list li { padding:.65rem .75rem; border-radius:8px; cursor:pointer; line-height:1.3; }
        .pe-list li[aria-selected="true"] { background:#e8f3da; }
        .pe-list li.is-note { cursor:default; color:#78716c; }
        .pe-more { margin-top:.6rem; font-size:.88rem; }
        .pe-more summary { cursor:pointer; text-decoration:underline; color:var(--km-text-muted); }
        .pe-more label { display:block; margin:.6rem 0 .4rem; }
        .pe-submit { width:100%; justify-content:center; font-size:1rem; padding:.85rem 1rem; }
        .pe-alt { text-align:center; margin:1.1rem 0 0; font-size:.88rem; }
        .pe-alt a { text-decoration:underline; color:var(--km-text-muted); }
    </style>

    @php
        $selectedProfession = collect($professions)->firstWhere('id', (int) old('profession_id', $profile->profession_id ?: $profile->professions->first()?->id));
    @endphp

    <div class="km-shell km-page">
        <div class="pe-wrap">
            <div class="km-page-head">
                <p class="km-eyebrow">{{ __('profile_essentials.eyebrow') }}</p>
                <h1>{{ __('profile_essentials.title') }}</h1>
                <p>{{ __('profile_essentials.intro') }}</p>
            </div>

            <form method="POST" action="{{ route('profile.essentials.update') }}" class="km-dark-card pe-card" autocomplete="off">
                @csrf
                @method('PATCH')

                <div class="pe-field">
                    <label for="pe-profession">{{ __('profile_essentials.profession_label') }}</label>
                    <div class="pe-combo" data-combo>
                        <input type="hidden" name="profession_id" value="{{ $selectedProfession['id'] ?? '' }}">
                        <input id="pe-profession" type="text" role="combobox" aria-expanded="false" aria-controls="pe-profession-list" aria-autocomplete="list"
                               aria-describedby="pe-profession-help" @error('profession_id') aria-invalid="true" @enderror
                               value="{{ $selectedProfession['label'] ?? '' }}" placeholder="{{ __('profile_essentials.profession_ph') }}">
                        <ul id="pe-profession-list" class="pe-list" role="listbox" aria-label="{{ __('profile_essentials.profession_label') }}" hidden></ul>
                    </div>
                    @error('profession_id') <p class="pe-error" role="alert">{{ $message }}</p> @enderror
                    <p class="pe-help" id="pe-profession-help">{{ $declared ? __('profile_essentials.profession_declared', ['value' => $declared]) : __('profile_essentials.profession_help') }}</p>
                    <details class="pe-more" @if (old('profession_other')) open @endif>
                        <summary>{{ __('profile_essentials.profession_missing') }}</summary>
                        <label for="pe-other">{{ __('profile_essentials.profession_other') }}</label>
                        <input id="pe-other" type="text" name="profession_other" maxlength="255" value="{{ old('profession_other') }}">
                    </details>
                </div>

                <div class="pe-field">
                    <label for="pe-city">{{ __('profile_essentials.city_label') }}</label>
                    <div class="pe-combo" data-combo data-url="{{ route('profile.essentials.cities') }}">
                        <input type="hidden" name="city_id" value="{{ old('city_id', $profile->city_id) }}">
                        <input id="pe-city" type="text" role="combobox" aria-expanded="false" aria-controls="pe-city-list" aria-autocomplete="list"
                               @error('city_id') aria-invalid="true" @enderror
                               value="{{ $cityLabel }}" placeholder="{{ __('profile_essentials.city_ph') }}">
                        <ul id="pe-city-list" class="pe-list" role="listbox" aria-label="{{ __('profile_essentials.city_label') }}" hidden></ul>
                    </div>
                    @error('city_id') <p class="pe-error" role="alert">{{ $message }}</p> @enderror
                </div>

                @if (in_array('phone', $missing, true))
                    <div class="pe-field">
                        <label for="pe-phone">{{ __('profile_essentials.phone_label') }}</label>
                        <input id="pe-phone" type="tel" name="phone" autocomplete="tel" maxlength="30" value="{{ old('phone') }}" @error('phone') aria-invalid="true" @enderror>
                        @error('phone') <p class="pe-error" role="alert">{{ $message }}</p> @enderror
                        @unless ($profile->show_phone)
                            <p class="pe-help">{{ __('profile_essentials.phone_help') }}</p>
                        @endunless
                    </div>
                @endif

                <button type="submit" class="km-cta-primary pe-submit">{{ __('profile_essentials.submit') }}</button>
            </form>

            <p class="pe-alt"><a href="{{ route('profile.edit') }}">{{ __('profile_essentials.full_profile') }}</a></p>
        </div>
    </div>

    {{-- JavaScript senza librerie: la pagina funziona anche con file CSS/JS compilati vecchi. --}}
    <script>
        (function () {
            const professions = @json($professions);
            const texts = @json(['none' => __('profile_essentials.no_results'), 'error' => __('profile_essentials.search_error')]);
            const plain = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

            document.querySelectorAll('[data-combo]').forEach((box) => {
                const hidden = box.querySelector('input[type=hidden]');
                const input = box.querySelector('[role=combobox]');
                const list = box.querySelector('[role=listbox]');
                const url = box.dataset.url;
                let options = [], active = -1, timer = null, request = 0, chosen = input.value;

                const close = () => {
                    list.hidden = true; active = -1;
                    input.setAttribute('aria-expanded', 'false');
                    input.removeAttribute('aria-activedescendant');
                };
                const note = (text) => {
                    options = []; active = -1;
                    const li = document.createElement('li');
                    li.className = 'is-note'; li.textContent = text;
                    list.replaceChildren(li); open();
                };
                const open = () => { list.hidden = false; input.setAttribute('aria-expanded', 'true'); };
                const highlight = (i) => {
                    active = i;
                    [...list.children].forEach((li, n) => li.setAttribute('aria-selected', n === i ? 'true' : 'false'));
                    const el = list.children[i];
                    if (el) { input.setAttribute('aria-activedescendant', el.id); el.scrollIntoView({ block: 'nearest' }); }
                };
                const pick = (o) => {
                    hidden.value = o.id; input.value = chosen = o.label;
                    input.removeAttribute('aria-invalid'); close();
                };
                const render = (found) => {
                    if (!found.length) return note(texts.none);
                    options = found;
                    list.replaceChildren(...found.map((o, n) => {
                        const li = document.createElement('li');
                        li.id = list.id + '-' + n; li.setAttribute('role', 'option'); li.textContent = o.label;
                        // mousedown: arriva prima del blur, che chiuderebbe l'elenco
                        li.addEventListener('mousedown', (e) => { e.preventDefault(); pick(o); });
                        return li;
                    }));
                    open(); highlight(-1);
                };
                const search = () => {
                    clearTimeout(timer);
                    const q = plain(input.value), turn = ++request;
                    if (!url) {
                        const hits = professions.filter((o) => !q || plain(o.label).includes(q));
                        // prima le voci che iniziano con il testo scritto
                        return render(hits.sort((a, b) => (plain(b.label).startsWith(q) ? 1 : 0) - (plain(a.label).startsWith(q) ? 1 : 0)));
                    }
                    if (q.length < 2) return close();
                    timer = setTimeout(async () => {
                        try {
                            const r = await fetch(url + '?q=' + encodeURIComponent(input.value.trim()), { headers: { Accept: 'application/json' } });
                            if (!r.ok) throw new Error(r.status);
                            const found = await r.json();
                            if (turn === request && document.activeElement === input) render(found);
                        } catch (e) { if (turn === request) note(texts.error); }
                    }, 200);
                };

                input.addEventListener('input', () => { hidden.value = ''; search(); });
                input.addEventListener('focus', () => { if (!hidden.value) search(); });
                input.addEventListener('blur', () => {
                    request++; clearTimeout(timer);
                    // Testo scritto per intero senza cliccare: vale se corrisponde a una sola voce.
                    if (!hidden.value && input.value.trim()) {
                        const q = plain(input.value);
                        const same = options.filter((o) => plain(o.label) === q || plain(o.label.replace(/\s*\([^)]*\)$/, '')) === q);
                        if (same.length === 1) pick(same[0]);
                    }
                    close();
                });
                input.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape') return close();
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (list.hidden) return search();
                        if (options.length) highlight((active + (e.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length);
                    }
                    if (e.key === 'Enter' && !list.hidden && options.length) {
                        e.preventDefault();
                        pick(options[active >= 0 ? active : 0]);
                    }
                });
            });
        })();
    </script>
</x-app-layout>

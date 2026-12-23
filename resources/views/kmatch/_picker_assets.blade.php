{{-- Stile e ricerca per kmatch._picker: includere una volta, dopo i riquadri. Senza JavaScript si vede l'elenco completo --}}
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
<script>
    document.querySelectorAll('.ki-box[data-max]').forEach(function (box) {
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

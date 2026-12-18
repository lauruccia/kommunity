{{--
    Stili delle pagine del percorso 1:1 ("Prenota con …" e pagina del singolo 1:1).
    Inline e non in kommunity.css: vanno online con il solo "Update from Remote".
    Prefisso .ko- per non collidere con il resto del sito.
--}}
@once
<style>
    .ko-page { padding-top: 1.6rem; padding-bottom: 4rem; color: #f8fafc; }
    .ko-back { display: inline-flex; align-items: center; gap: .35rem; margin-bottom: .9rem; color: rgba(248,250,252,.62); font-size: .88rem; text-decoration: none; }
    .ko-back:hover { color: #fff; }
    .ko-eyebrow { font-size: .7rem; font-weight: 800; letter-spacing: .2em; text-transform: uppercase; color: #8bc53f; margin: 0 0 .35rem; }
    .ko-muted { color: rgba(248,250,252,.64); }
    .ko-small { font-size: .82rem; }
    .ko-card { background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.1); border-radius: 20px; padding: 1.25rem; }
    .ko-card h2 { font-size: 1.05rem; font-weight: 800; margin: 0 0 .7rem; color: #f8fafc; letter-spacing: -.01em; }
    .ko-card h3 { font-size: .74rem; font-weight: 800; letter-spacing: .16em; text-transform: uppercase; color: rgba(248,250,252,.55); margin: 0 0 .35rem; }
    .ko-stack { display: grid; gap: 1rem; }
    .ko-layout { display: grid; gap: 1rem; }
    @media (min-width: 980px) { .ko-layout { grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); align-items: start; } }

    /* Testata persona */
    .ko-hero { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; margin-bottom: 1.1rem; }
    .ko-hero h1 { font-size: clamp(1.4rem, 3vw, 2rem); font-weight: 800; letter-spacing: -.02em; margin: 0; color: #f8fafc; }
    .ko-hero .ko-sub { margin: .25rem 0 0; color: rgba(248,250,252,.66); font-size: .92rem; }
    .ko-avatar { width: 64px; height: 64px; border-radius: 999px; object-fit: cover; flex-shrink: 0; border: 2px solid rgba(139,197,63,.5); background: rgba(255,255,255,.08);
        display: inline-flex; align-items: center; justify-content: center; font-weight: 900; color: #9ad84a; font-size: 1.4rem; }
    .ko-avatar-sm { width: 44px; height: 44px; font-size: 1rem; }
    .ko-chip { display: inline-flex; align-items: center; gap: .35rem; padding: .28rem .7rem; border-radius: 999px; font-size: .76rem; font-weight: 700;
        background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.14); color: rgba(248,250,252,.8); }
    .ko-chip-green { background: rgba(139,197,63,.12); border-color: rgba(139,197,63,.4); color: #b5e27a; }
    .ko-chips { display: flex; flex-wrap: wrap; gap: .45rem; margin-top: .55rem; }

    /* Bottoni */
    .ko-btn { display: inline-flex; align-items: center; justify-content: center; gap: .45rem; border-radius: 999px; padding: .7rem 1.25rem; font: inherit; font-size: .9rem; font-weight: 800;
        border: 1px solid rgba(255,255,255,.18); background: rgba(255,255,255,.07); color: #f8fafc; text-decoration: none; cursor: pointer; white-space: nowrap; transition: background .2s, border-color .2s, opacity .2s; }
    .ko-btn:hover { background: rgba(255,255,255,.13); }
    .ko-btn-primary { background: #8bc53f; border-color: #8bc53f; color: #020b12; }
    .ko-btn-primary:hover { background: #9ad84a; }
    .ko-btn-lg { padding: .85rem 1.6rem; font-size: 1rem; }
    .ko-btn-danger { border-color: rgba(248,113,113,.4); color: #fca5a5; background: rgba(248,113,113,.08); }
    .ko-btn-sm { padding: .42rem .85rem; font-size: .8rem; }
    .ko-btn[disabled] { opacity: .45; cursor: not-allowed; }
    .ko-link { color: #9ad84a; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; }
    .ko-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; }

    /* Campi */
    .ko-field { display: grid; gap: .35rem; margin-bottom: .9rem; }
    .ko-field label, .ko-label { font-size: .78rem; font-weight: 800; color: rgba(248,250,252,.82); }
    .ko-help { font-size: .76rem; color: rgba(248,250,252,.55); margin: 0; line-height: 1.45; }
    .ko-input { width: 100%; border-radius: 14px; border: 1px solid rgba(255,255,255,.16); background: rgba(2,11,18,.55); color: #f8fafc; padding: .7rem .85rem; font: inherit; font-size: .9rem; }
    .ko-input:focus { outline: none; border-color: #8bc53f; box-shadow: 0 0 0 3px rgba(139,197,63,.18); }
    textarea.ko-input { resize: vertical; min-height: 4.2rem; }
    .ko-grid-2 { display: grid; gap: .8rem; }
    @media (min-width: 640px) { .ko-grid-2 { grid-template-columns: 1fr 1fr; } }

    /* Avvisi */
    .ko-note { border-radius: 14px; padding: .75rem .95rem; font-size: .86rem; line-height: 1.5; border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.04); }
    .ko-note-green { border-color: rgba(139,197,63,.35); background: rgba(139,197,63,.08); color: #d9f2b8; }
    .ko-note-amber { border-color: rgba(245,158,11,.35); background: rgba(245,158,11,.08); color: #fde68a; }
    .ko-note-red { border-color: rgba(248,113,113,.35); background: rgba(248,113,113,.08); color: #fecaca; }

    /* Calendario a pillole */
    .ko-layout > *, .ko-card, .ko-week { min-width: 0; }
    .ko-week { margin-top: 1rem; }
    .ko-week:first-of-type { margin-top: .4rem; }
    .ko-week-title { font-size: .72rem; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: rgba(248,250,252,.5); margin: 0 0 .5rem; }
    .ko-pills { display: grid; gap: .5rem; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
    @media (max-width: 639px) {
        .ko-pills { grid-auto-flow: column; grid-template-columns: none; grid-auto-columns: 150px; overflow-x: auto; padding-bottom: .35rem; scroll-snap-type: x mandatory; }
        .ko-pill { scroll-snap-align: start; }
    }
    .ko-pill { position: relative; display: block; cursor: pointer; }
    .ko-pill input { position: absolute; opacity: 0; pointer-events: none; }
    .ko-pill span { display: grid; gap: .1rem; padding: .6rem .75rem; border-radius: 14px; border: 1px solid rgba(139,197,63,.4); background: rgba(139,197,63,.09); transition: background .15s, border-color .15s, transform .15s; }
    .ko-pill strong { font-size: .86rem; color: #f8fafc; }
    .ko-pill em { font-style: normal; font-size: .74rem; color: rgba(248,250,252,.62); }
    .ko-pill:hover span { background: rgba(139,197,63,.18); }
    .ko-pill input:checked + span { background: #8bc53f; border-color: #8bc53f; transform: translateY(-1px); box-shadow: 0 8px 22px rgba(139,197,63,.28); }
    .ko-pill input:checked + span strong, .ko-pill input:checked + span em { color: #020b12; }
    .ko-pill input:focus-visible + span { outline: 2px solid #fff; outline-offset: 2px; }
    .ko-pill.is-taken { cursor: not-allowed; }
    .ko-pill.is-taken span { border-color: rgba(255,255,255,.08); background: rgba(255,255,255,.025); }
    .ko-pill.is-taken strong { color: rgba(248,250,252,.35); text-decoration: line-through; }
    .ko-pill.is-taken em { color: rgba(248,250,252,.35); }
    .ko-legend { display: flex; flex-wrap: wrap; gap: .9rem; font-size: .76rem; color: rgba(248,250,252,.6); margin-top: .35rem; }
    .ko-legend i { display: inline-block; width: .8rem; height: .8rem; border-radius: 4px; margin-right: .3rem; vertical-align: -1px; }

    /* Barra del percorso */
    .ko-steps { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 0; margin: .2rem 0 1.2rem; list-style: none; padding: 0; counter-reset: ko; }
    .ko-step { position: relative; text-align: center; font-size: .74rem; font-weight: 700; color: rgba(248,250,252,.5); }
    .ko-step::before { content: ""; position: absolute; top: 15px; left: calc(-50% + 18px); right: calc(50% + 18px); height: 2px; background: rgba(255,255,255,.12); }
    .ko-step:first-child::before { display: none; }
    .ko-step .ko-dot { position: relative; z-index: 1; margin: 0 auto .4rem; width: 32px; height: 32px; border-radius: 999px; display: flex; align-items: center; justify-content: center;
        border: 2px solid rgba(255,255,255,.2); background: #031822; color: rgba(248,250,252,.55); font-size: .8rem; font-weight: 900; }
    .ko-step.is-done { color: #b5e27a; }
    .ko-step.is-done::before, .ko-step.is-current::before { background: #8bc53f; }
    .ko-step.is-done .ko-dot { background: #8bc53f; border-color: #8bc53f; color: #020b12; }
    .ko-step.is-current { color: #f8fafc; }
    .ko-step.is-current .ko-dot { border-color: #8bc53f; color: #9ad84a; box-shadow: 0 0 0 0 rgba(139,197,63,.55); animation: ko-pulse 1.8s infinite; }
    .ko-step.is-skipped .ko-dot { border-style: dashed; }
    .ko-step small { display: block; font-weight: 600; font-size: .68rem; color: rgba(248,250,252,.4); }
    @keyframes ko-pulse { 0% { box-shadow: 0 0 0 0 rgba(139,197,63,.5); } 70% { box-shadow: 0 0 0 10px rgba(139,197,63,0); } 100% { box-shadow: 0 0 0 0 rgba(139,197,63,0); } }
    @media (prefers-reduced-motion: reduce) { .ko-step.is-current .ko-dot { animation: none; } }
    @media (max-width: 520px) { .ko-step { font-size: .64rem; } .ko-step .ko-dot { width: 26px; height: 26px; } .ko-step::before { top: 12px; } }
    .ko-stopped { display: flex; align-items: center; gap: .5rem; margin-bottom: 1rem; }

    /* Azione principale */
    .ko-next { border-color: rgba(139,197,63,.38); background: linear-gradient(135deg, rgba(139,197,63,.13), rgba(45,212,191,.05)); }
    .ko-next h2 { font-size: 1.25rem; }
    .ko-next p { margin: 0 0 1rem; color: rgba(248,250,252,.78); line-height: 1.55; }

    /* Dettagli */
    .ko-dl { display: grid; gap: .55rem; margin: 0; }
    .ko-dl div { display: grid; grid-template-columns: 7.5rem minmax(0, 1fr); gap: .6rem; align-items: baseline; }
    .ko-dl dt { font-size: .76rem; font-weight: 800; color: rgba(248,250,252,.55); }
    .ko-dl dd { margin: 0; font-size: .9rem; color: #f8fafc; word-break: break-word; }
    .ko-text { font-size: .9rem; line-height: 1.55; color: rgba(248,250,252,.88); margin: 0; white-space: pre-line; }
    .ko-sep { border: 0; border-top: 1px solid rgba(255,255,255,.08); margin: 1rem 0; }
    .ko-details > summary { cursor: pointer; font-weight: 800; font-size: .92rem; color: #f8fafc; list-style: none; display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .ko-details > summary::-webkit-details-marker { display: none; }
    .ko-details > summary::after { content: "+"; font-size: 1.1rem; color: #8bc53f; }
    .ko-details[open] > summary::after { content: "–"; }
    .ko-details > div { margin-top: .9rem; }
    .ko-timeline { list-style: none; margin: 0; padding: 0; display: grid; gap: .45rem; font-size: .84rem; color: rgba(248,250,252,.72); }
    .ko-timeline li::before { content: "•"; color: #8bc53f; margin-right: .45rem; }

    /* Feedback */
    .ko-stars { position: relative; display: inline-flex; flex-direction: row-reverse; justify-content: flex-end; justify-self: start; gap: .25rem; }
    .ko-stars input { position: absolute; left: 0; top: 0; width: 1px; height: 1px; margin: 0; opacity: 0; pointer-events: none; }
    .ko-stars label { font-size: 2.1rem; line-height: 1; cursor: pointer; color: rgba(255,255,255,.2); transition: color .12s, transform .12s; }
    .ko-stars label:hover, .ko-stars label:hover ~ label, .ko-stars input:checked ~ label { color: #fcd34d; }
    .ko-stars label:hover { transform: scale(1.08); }
    .ko-stars input:focus-visible + label { outline: 2px solid #fff; outline-offset: 2px; border-radius: 6px; }
    .ko-meaning { min-height: 1.3em; margin: .35rem 0 0; font-size: .86rem; color: #fde68a; }
    .ko-tags { display: flex; flex-wrap: wrap; gap: .4rem; }
    .ko-tag { position: relative; cursor: pointer; }
    .ko-tag input { position: absolute; opacity: 0; pointer-events: none; }
    .ko-tag span { display: inline-block; padding: .4rem .8rem; border-radius: 999px; border: 1px solid rgba(255,255,255,.16); background: rgba(255,255,255,.04); font-size: .8rem; font-weight: 700; color: rgba(248,250,252,.72); }
    .ko-tag input:checked + span { background: rgba(45,212,191,.16); border-color: rgba(45,212,191,.5); color: #5eead4; }
    .ko-yesno { display: flex; flex-wrap: wrap; gap: .5rem; }
    .ko-yesno label { position: relative; cursor: pointer; }
    .ko-yesno input { position: absolute; opacity: 0; pointer-events: none; }
    .ko-yesno span { display: inline-block; padding: .6rem 1.2rem; border-radius: 999px; border: 1px solid rgba(255,255,255,.18); background: rgba(255,255,255,.05); font-weight: 800; font-size: .88rem; }
    .ko-yesno input:checked + span { background: #8bc53f; border-color: #8bc53f; color: #020b12; }
    .ko-yesno input:focus-visible + span { outline: 2px solid #fff; outline-offset: 2px; }
    .ko-review { border-radius: 16px; border: 1px solid rgba(251,191,36,.25); background: rgba(251,191,36,.05); padding: .9rem 1rem; }
    .ko-review .ko-review-stars { color: #fcd34d; letter-spacing: .1em; }
    .ko-flash { margin-bottom: 1rem; }
</style>
@endonce

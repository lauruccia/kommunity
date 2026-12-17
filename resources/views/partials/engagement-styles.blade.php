{{--
    Stili comuni delle pagine "engagement" (QR, check-in, bacheca, statistiche leader).
    Inline e non in kommunity.css: così vanno online con il solo "Update from Remote".
    Prefisso .kx- per non collidere con il resto del sito. Includere una volta per pagina.
--}}
@once
<style>
    .kx-page { padding-top: 2rem; padding-bottom: 4rem; color: #f8fafc; }
    .kx-head { margin-bottom: 1.4rem; }
    .kx-eyebrow { font-size: .72rem; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; color: #8bc53f; margin: 0 0 .4rem; }
    .kx-head h1 { font-size: clamp(1.5rem, 3vw, 2.1rem); font-weight: 700; letter-spacing: -.02em; margin: 0; color: #f8fafc; }
    .kx-head p { margin: .5rem 0 0; color: rgba(248,250,252,.68); max-width: 62ch; line-height: 1.55; }
    .kx-back { display: inline-block; margin-bottom: .8rem; color: rgba(248,250,252,.6); font-size: .88rem; text-decoration: none; }
    .kx-back:hover { color: #fff; }
    .kx-card { background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.1); border-radius: 20px; padding: 1.25rem; }
    .kx-card + .kx-card { margin-top: 1rem; }
    .kx-grid > .kx-card + .kx-card { margin-top: 0; }
    .kx-card h2 { font-size: 1.05rem; font-weight: 700; margin: 0 0 .6rem; color: #f8fafc; }
    .kx-muted { color: rgba(248,250,252,.62); }
    .kx-small { font-size: .82rem; }
    .kx-grid { display: grid; gap: 1rem; }
    @media (min-width: 900px) { .kx-grid-2 { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } .kx-grid-side { grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); } }
    .kx-btn { display: inline-flex; align-items: center; justify-content: center; gap: .45rem; border-radius: 999px; padding: .65rem 1.15rem; font: inherit; font-size: .88rem; font-weight: 700;
        border: 1px solid rgba(255,255,255,.18); background: rgba(255,255,255,.07); color: #f8fafc; text-decoration: none; cursor: pointer; white-space: nowrap; transition: background .2s, border-color .2s; }
    .kx-btn:hover { background: rgba(255,255,255,.13); }
    .kx-btn-primary { background: #8bc53f; border-color: #8bc53f; color: #020b12; }
    .kx-btn-primary:hover { background: #9ad84a; }
    .kx-btn-danger { border-color: rgba(248,113,113,.4); color: #fca5a5; background: rgba(248,113,113,.08); }
    .kx-btn-sm { padding: .4rem .8rem; font-size: .8rem; }
    .kx-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    .kx-input, .kx-select, .kx-textarea { width: 100%; box-sizing: border-box; border-radius: 12px; border: 1px solid rgba(255,255,255,.16); background: rgba(2,11,18,.55);
        color: #f8fafc; padding: .65rem .8rem; font: inherit; font-size: .92rem; }
    .kx-input:focus, .kx-select:focus, .kx-textarea:focus { outline: none; border-color: #8bc53f; box-shadow: 0 0 0 3px rgba(139,197,63,.2); }
    .kx-select option { color: #020b12; }
    .kx-label { display: block; font-size: .8rem; font-weight: 600; color: rgba(248,250,252,.75); margin: 0 0 .3rem; }
    .kx-field { margin-bottom: .85rem; }
    .kx-error { color: #fca5a5; font-size: .8rem; margin-top: .25rem; }
    .kx-pill { display: inline-flex; align-items: center; gap: .3rem; border-radius: 999px; padding: .2rem .65rem; font-size: .72rem; font-weight: 700; letter-spacing: .02em;
        background: rgba(255,255,255,.08); color: rgba(248,250,252,.8); border: 1px solid rgba(255,255,255,.12); white-space: nowrap; }
    .kx-pill-green { background: rgba(139,197,63,.16); color: #b6e27a; border-color: rgba(139,197,63,.35); }
    .kx-pill-teal { background: rgba(45,212,191,.14); color: #5eead4; border-color: rgba(45,212,191,.35); }
    .kx-pill-amber { background: rgba(251,191,36,.14); color: #fcd34d; border-color: rgba(251,191,36,.35); }
    .kx-pill-red { background: rgba(248,113,113,.14); color: #fca5a5; border-color: rgba(248,113,113,.35); }
    .kx-pill-sky { background: rgba(56,189,248,.14); color: #7dd3fc; border-color: rgba(56,189,248,.35); }
    .kx-tabs { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: 1rem; }
    .kx-tab { border-radius: 999px; padding: .45rem .95rem; font-size: .85rem; font-weight: 600; color: rgba(248,250,252,.75); text-decoration: none;
        border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.03); }
    .kx-tab.is-active { background: rgba(139,197,63,.18); border-color: rgba(139,197,63,.45); color: #fff; }
    .kx-avatar { width: 40px; height: 40px; border-radius: 50%; flex-shrink: 0; object-fit: cover; display: inline-flex; align-items: center; justify-content: center;
        background: rgba(139,197,63,.18); color: #9ad84a; font-weight: 700; font-size: .8rem; border: 1px solid rgba(139,197,63,.35); overflow: hidden; }
    .kx-row { display: flex; align-items: center; gap: .75rem; }
    .kx-empty { text-align: center; padding: 2.2rem 1rem; }
    .kx-empty-icon { font-size: 2rem; margin-bottom: .4rem; }
    .kx-kpis { display: grid; gap: .8rem; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 1rem; }
    @media (min-width: 900px) { .kx-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .kx-kpi { background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.1); border-radius: 18px; padding: 1rem; }
    .kx-kpi-value { font-size: 1.7rem; font-weight: 800; letter-spacing: -.02em; color: #fff; line-height: 1.1; }
    .kx-kpi-label { font-size: .78rem; color: rgba(248,250,252,.62); margin-top: .25rem; }
    .kx-table-wrap { overflow-x: auto; }
    .kx-table { width: 100%; border-collapse: collapse; font-size: .86rem; }
    .kx-table th { text-align: left; font-size: .7rem; letter-spacing: .12em; text-transform: uppercase; color: rgba(248,250,252,.5); font-weight: 700; padding: .55rem .6rem; border-bottom: 1px solid rgba(255,255,255,.1); white-space: nowrap; }
    .kx-table td { padding: .65rem .6rem; border-bottom: 1px solid rgba(255,255,255,.06); vertical-align: middle; color: rgba(248,250,252,.88); }
    .kx-table td.kx-num, .kx-table th.kx-num { text-align: center; }
    .kx-alert { border-radius: 14px; padding: .8rem 1rem; font-size: .9rem; margin-bottom: 1rem; background: rgba(139,197,63,.12); border: 1px solid rgba(139,197,63,.35); color: #d9f99d; }
    .kx-alert-warn { background: rgba(251,191,36,.1); border-color: rgba(251,191,36,.35); color: #fde68a; }
</style>
@endonce

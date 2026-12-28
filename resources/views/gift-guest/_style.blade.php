@include('event-guests._style')
<style>
    .gg-person{display:flex;gap:1rem;align-items:center;margin:1.1rem 0 .8rem}
    .gg-photo{flex:0 0 auto;width:4.6rem;height:4.6rem;border-radius:50%;object-fit:cover;background:rgba(139,197,63,.18);color:#b6e27a;display:grid;place-items:center;font-size:1.7rem;font-weight:800}
    .gg-name{font-size:1.2rem;font-weight:800;line-height:1.25;overflow-wrap:anywhere}
    .gg-slots{display:grid;grid-template-columns:repeat(auto-fill,minmax(8rem,1fr));gap:.5rem;margin-top:.8rem}
    .gg-slot{position:relative;cursor:pointer}
    .gg-slot input{position:absolute;opacity:0;inset:0;width:100%;height:100%;cursor:pointer}
    .gg-slot span{display:block;padding:.65rem .8rem;border-radius:.8rem;border:1px solid rgba(255,255,255,.22);background:rgba(255,255,255,.05);font-size:.9rem;line-height:1.35}
    .gg-slot strong{display:block;font-size:1.05rem}
    .gg-slot input:checked + span{border-color:#8bc53f;background:rgba(139,197,63,.22)}
    .gg-slot input:focus-visible + span{outline:2px solid #8bc53f;outline-offset:2px}
    .gg textarea,.gg input[type=datetime-local]{width:100%;box-sizing:border-box;padding:.75rem .9rem;border-radius:.7rem;border:1px solid rgba(255,255,255,.22);background:rgba(255,255,255,.06);color:#f1f5f9;font-size:16px;color-scheme:dark}
    .gg textarea:focus,.gg input[type=datetime-local]:focus{outline:2px solid #8bc53f;outline-offset:1px}
    .gg details{margin-top:1.2rem}
    .gg summary{cursor:pointer;font-weight:700;color:#b6e27a}
    .gg-link{background:none;border:0;padding:.3rem 0;color:rgba(232,240,245,.8);font-size:.88rem;text-decoration:underline;text-underline-offset:3px;cursor:pointer}
</style>

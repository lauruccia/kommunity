<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <style>
        .ka-field { display:grid; gap:.6rem; }
        .ka-cols { display:grid; gap:.8rem; grid-template-columns:minmax(0,1fr); }
        @media (min-width: 900px) { .ka-cols { grid-template-columns:minmax(0,1fr) minmax(0,1fr); } }
        .ka-box { border-radius:14px; padding:.8rem 1rem; white-space:pre-line; line-height:1.55; font-size:.95rem; }
        .ka-old { background:rgba(255,255,255,.04); color:rgba(255,255,255,.6); border:1px solid rgba(255,255,255,.08); }
        .ka-new { background:rgba(139,197,63,.08); border:1px solid rgba(139,197,63,.35); }
        .ka-label { font-size:.75rem; letter-spacing:.08em; text-transform:uppercase; opacity:.65; margin-bottom:.3rem; }
        .ka-check { display:flex; gap:.6rem; align-items:center; font-weight:700; cursor:pointer; }
        .ka-check input { width:1.15rem; height:1.15rem; accent-color:#8bc53f; }
        .ka-chips { display:flex; flex-wrap:wrap; gap:.5rem; }
        .ka-chip { display:flex; gap:.45rem; align-items:center; padding:.45rem .8rem; border-radius:999px; border:1px solid rgba(139,197,63,.35); background:rgba(139,197,63,.08); cursor:pointer; }
        .ka-chip input { accent-color:#8bc53f; }
    </style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.guide') }}#ai">← {{ __('kmatch_guide.title') }}</a></p>

        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_guide.apply_title') }}</h1>
            <p>{{ __('kmatch_guide.apply_intro') }}</p>
        </div>

        <form method="POST" action="{{ route('kmatch.apply.save') }}" style="display:grid;gap:1rem;">
            @csrf

            @foreach ($proposal['texts'] as $field => $new)
                <section class="km-dark-card km-box ka-field">
                    <label class="ka-check">
                        <input type="checkbox" name="texts[]" value="{{ $field }}" checked>
                        {{ __('kmatch_guide.field_' . $field) }}
                    </label>
                    <div class="ka-cols">
                        <div>
                            <div class="ka-label">{{ __('kmatch_guide.apply_before') }}</div>
                            <div class="ka-box ka-old">{{ filled($profile->{$field}) ? strip_tags((string) $profile->{$field}) : '—' }}</div>
                        </div>
                        <div>
                            <div class="ka-label">{{ __('kmatch_guide.apply_after') }}</div>
                            <div class="ka-box ka-new">{{ $new }}</div>
                        </div>
                    </div>
                </section>
            @endforeach

            @if ($professions->isNotEmpty())
                <section class="km-dark-card km-box ka-field">
                    <strong>{{ __('kmatch_guide.apply_seeking') }}</strong>
                    <div class="ka-chips">
                        @foreach ($professions as $id => $name)
                            <label class="ka-chip"><input type="checkbox" name="seeking[]" value="{{ $id }}" checked> {{ $name }}</label>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($clientTypes->isNotEmpty())
                <section class="km-dark-card km-box ka-field">
                    <strong>{{ __('kmatch_guide.apply_clients') }}</strong>
                    <div class="ka-chips">
                        @foreach ($clientTypes as $id => $name)
                            <label class="ka-chip"><input type="checkbox" name="clients[]" value="{{ $id }}" checked> {{ $name }}</label>
                        @endforeach
                    </div>
                </section>
            @endif

            <div style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;">
                <button type="submit" class="km-cta-primary">{{ __('kmatch_guide.apply_save') }}</button>
                <a href="{{ route('kmatch.guide') }}#ai" class="km-cta-secondary">{{ __('kmatch_guide.apply_cancel') }}</a>
                <span class="km-help">{{ __('kmatch_guide.apply_undo_note') }}</span>
            </div>
        </form>
    </div>
</x-app-layout>

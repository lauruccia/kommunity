<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')
    <style>
        .kpa-item { display: flex; flex-wrap: wrap; align-items: center; gap: .8rem 1rem; padding: .9rem 0; border-top: 1px solid rgba(255,255,255,.08); }
        .kpa-item:first-of-type { border-top: 0; }
        .kpa-main { flex: 1 1 260px; min-width: 0; overflow-wrap: anywhere; }
        .kpa-main strong { color: #f8fafc; }
        .kpa-item details summary { list-style: none; }
        .kpa-item details summary::-webkit-details-marker { display: none; }
        .kpa-item details[open] { flex-basis: 100%; }
        .kpa-reason { margin-top: .7rem; display: grid; gap: .5rem; max-width: 460px; }
        .kpa-check { display: flex; align-items: center; gap: .55rem; font-size: .9rem; color: #f8fafc; }
    </style>

    @php $full = $chapter->max_members !== null && $memberCount >= $chapter->max_members; @endphp

    <div class="km-shell kx-page">
        <div class="kx-head" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-end;justify-content:space-between;">
            <div>
                <p class="kx-eyebrow">{{ __('planet_admin.eyebrow') }}</p>
                <h1>{{ __('planet_admin.title', ['planet' => $chapter->name]) }}</h1>
                <p>
                    {{ __('planet_admin.occupancy') }}: <strong style="color:#fff;">{{ $memberCount }}{{ $chapter->max_members !== null ? ' / ' . $chapter->max_members : '' }}</strong>
                    @if ($full)
                        <span class="kx-pill kx-pill-amber">{{ __('planet_admin.full') }}</span>
                    @elseif ($chapter->max_members === null)
                        ({{ __('planet_admin.no_limit') }})
                    @endif
                </p>
            </div>
            @if ($chapters->count() > 1)
                <div style="min-width:220px;">
                    <label class="kx-label" for="kpa-planet">{{ __('planet_admin.choose') }}</label>
                    <select id="kpa-planet" class="kx-select" onchange="window.location = this.value">
                        @foreach ($chapters as $c)
                            <option value="{{ route('planet-admin.show', $c) }}" @selected($c->id === $chapter->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        <nav class="kx-tabs">
            @foreach ($sections as $s)
                <a href="{{ route('planet-admin.show', [$chapter, $s]) }}" class="kx-tab {{ $s === $section ? 'is-active' : '' }}" @if ($s === $section) aria-current="page" @endif>
                    {{ __('planet_admin.tab_' . $s) }}@if ($s === 'richieste' && $todo) ({{ $todo }})@endif
                </a>
            @endforeach
        </nav>

        @if ($errors->any())
            <div class="kx-alert kx-alert-warn" role="alert">{{ $errors->first() }}</div>
        @endif

        @include('planet-admin._' . $section)
    </div>
</x-app-layout>

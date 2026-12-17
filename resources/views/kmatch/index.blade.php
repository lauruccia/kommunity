<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch.index_title') }}</h1>
            <p>{{ __('kmatch.index_intro') }}</p>
            @if ($enabled)
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin:.6rem 0;">
                    <a href="{{ route('kmatch.discover') }}" class="km-cta-primary">{{ __('kmatch_discover.cta') }}</a>
                    <a href="{{ route('kmatch.introductions') }}" class="km-cta-secondary">
                        {{ __('kmatch_intro.title') }}
                        @if ($introsToDo > 0)
                            <span style="display:inline-grid;place-items:center;min-width:1.3rem;height:1.3rem;border-radius:999px;background:#f59e0b;color:#1c1917;font-size:.75rem;font-weight:700;margin-left:.35rem;">{{ $introsToDo }}</span>
                        @endif
                    </a>
                </div>
            @endif
            <p class="km-page-links">
                <a href="{{ route('kmatch.guide') }}">{{ __('kmatch_guide.link') }}</a>
                · <a href="{{ route('profile.notifications.edit') }}">{{ __('kmatch.prefs_link') }}</a>
            </p>
        </div>

        @if ($open->isEmpty() && $past->isEmpty())
            <div class="km-dark-panel km-empty">
                <div class="km-empty-icon">✨</div>
                <h2>{{ $enabled ? __('kmatch.empty_title') : __('kmatch.disabled') }}</h2>
                <p>{{ __('kmatch.empty_body') }}</p>
                <a href="{{ route('kmatch.guide') }}" class="km-cta-primary">{{ __('kmatch.empty_cta') }}</a>
            </div>
        @endif

        @if ($open->isNotEmpty())
            <p class="km-section-title">{{ __('kmatch.open_section') }}</p>
            <div class="km-match-grid">
                @foreach ($open as $m)
                    @php $p = $m->matchedUser?->memberProfile; @endphp
                    <a href="{{ route('kmatch.show', $m) }}" class="km-dark-card km-dark-card-interactive km-match-card">
                        @include('kmatch._avatar', ['user' => $m->matchedUser])
                        <div class="km-match-meta">
                            <div class="km-match-name">{{ $m->matchedUser?->name }}</div>
                            <div class="km-match-sub">{{ $p?->professions->pluck('name')->take(2)->join(', ') }}{{ $p?->city ? ' · ' . $p->city->name : '' }}</div>
                            <div style="margin-top:.45rem;display:flex;gap:.35rem;flex-wrap:wrap;">
                                <span class="km-badge km-badge-green">{{ $m->displayStatusLabel() }}</span>
                                @if ($m->source === 'concierge')<span class="km-badge">{{ __('kmatch.concierge_badge') }}</span>@endif
                                @if ($m->expires_at)<span class="km-badge">{{ __('kmatch.expires_in', ['days' => max(0, (int) now()->diffInDays($m->expires_at, false))]) }}</span>@endif
                            </div>
                        </div>
                        <div class="km-score-ring" style="--p: {{ $m->score }};"><span>{{ $m->score }}%</span></div>
                    </a>
                @endforeach
            </div>
        @endif

        @if ($past->isNotEmpty())
            <p class="km-section-title">{{ __('kmatch.past_section') }}</p>
            <div class="km-match-grid">
                @foreach ($past as $m)
                    <a href="{{ route('kmatch.show', $m) }}" class="km-dark-card km-match-card" style="opacity:.85;">
                        @include('kmatch._avatar', ['user' => $m->matchedUser])
                        <div class="km-match-meta">
                            <div class="km-match-name">{{ $m->matchedUser?->name }}</div>
                            <div class="km-match-sub">{{ $m->created_at->format('d/m/Y') }}</div>
                            <div style="margin-top:.45rem;"><span class="km-badge">{{ $m->displayStatusLabel() }}</span></div>
                        </div>
                        <div class="km-score-ring" style="--p: {{ $m->score }};"><span>{{ $m->score }}%</span></div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>

<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <style>
        .kdisc-grid { display:grid; gap:1rem; grid-template-columns:repeat(auto-fill, minmax(min(100%, 300px), 1fr)); }
        .kdisc-card { display:flex; flex-direction:column; gap:.8rem; }
        .kdisc-head { display:flex; gap:.8rem; align-items:center; }
        .kdisc-reasons { margin:0; padding-left:1rem; line-height:1.45; font-size:.9rem; }
        .kdisc-actions { display:flex; gap:.5rem; margin-top:auto; }
        .kdisc-actions form { flex:1; }
        .kdisc-actions button { width:100%; justify-content:center; }
    </style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>

        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_discover.title') }}</h1>
            <p>{{ __('kmatch_discover.intro') }}</p>
        </div>

        @if (! $eligible)
            <div class="km-dark-panel km-empty">
                <div class="km-empty-icon">✨</div>
                <h2>{{ __('kmatch_discover.not_eligible_title') }}</h2>
                @if (! empty($issues))
                    <p>{{ __('kmatch_discover.issues_intro') }}</p>
                    <ul style="list-style:none;padding:0;margin:.8rem auto 1.2rem;max-width:36rem;text-align:left;display:grid;gap:.5rem;">
                        @foreach ($issues as $issue)
                            @php
                                $fix = match ($issue) {
                                    'disabled', 'paused' => route('profile.notifications.edit'),
                                    'subscription' => route('subscriptions.index'),
                                    'onboarding', 'no_profile' => route('profile.edit'),
                                    default => null,
                                };
                            @endphp
                            <li style="display:flex;gap:.6rem;align-items:flex-start;">
                                <span style="color:#f59e0b;font-weight:800;">!</span>
                                <span>{{ __('kmatch_discover.issue_' . $issue) }}
                                    @if ($fix) <a href="{{ $fix }}" style="text-decoration:underline;">{{ __('kmatch_discover.issue_fix') }}</a> @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p>{{ __('kmatch_discover.not_eligible_body') }}</p>
                @endif
                <a href="{{ route('kmatch.guide') }}" class="km-cta-primary">{{ __('kmatch_guide.link') }}</a>
            </div>
        @elseif ($limitReached)
            <div class="km-dark-panel km-empty">
                <div class="km-empty-icon">⏳</div>
                <h2>{{ __('kmatch_discover.limit_title') }}</h2>
                <p>{{ __('kmatch_discover.limit_body') }}</p>
            </div>
        @elseif (empty($suggestions))
            <div class="km-dark-panel km-empty">
                <div class="km-empty-icon">🔭</div>
                <h2>{{ __('kmatch_discover.empty_title') }}</h2>
                <p>{{ __('kmatch_discover.empty_body') }}</p>
                <a href="{{ route('kmatch.guide') }}" class="km-cta-secondary">{{ __('kmatch_guide.link') }}</a>
            </div>
        @else
            <div class="kdisc-grid">
                @foreach ($suggestions as $s)
                    @php
                        $u = $users[$s['user_id']] ?? null;
                        if (! $u) { continue; }
                        $p = $u->memberProfile;
                        $profileUrl = $u->memberOnepage?->slug ? route('members.show', $u->memberOnepage->slug) : null;
                        $reasons = collect($s['reasons'])
                            ->map(fn ($r) => __('kmatch.reason_' . ($r['key'] ?? ''), array_merge(['name' => $u->name], (array) ($r['params'] ?? []))))
                            ->reject(fn ($t) => str_starts_with($t, 'kmatch.'))
                            ->take(3);
                    @endphp
                    <div class="km-dark-card km-box kdisc-card">
                        <div class="kdisc-head">
                            @include('kmatch._avatar', ['user' => $u])
                            <div style="flex:1;min-width:0;">
                                <div style="font-weight:700;color:var(--km-text);">{{ $u->name }}</div>
                                <div class="km-muted" style="font-size:.85rem;">{{ $p?->professions->pluck('name')->take(2)->join(', ') }}{{ $p?->city ? ' · ' . $p->city->name : '' }}</div>
                            </div>
                            <div class="km-score-ring" style="--p: {{ $s['score'] }};"><span>{{ $s['score'] }}%</span></div>
                        </div>
                        @if ($reasons->isNotEmpty())
                            <ul class="kdisc-reasons">
                                @foreach ($reasons as $reason)
                                    <li>{{ $reason }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($profileUrl)
                            <a href="{{ $profileUrl }}" class="km-help" style="margin:0;">{{ __('kmatch.profile_link') }} →</a>
                        @endif
                        <div class="kdisc-actions">
                            <form method="POST" action="{{ route('kmatch.decide', $u) }}">
                                @csrf
                                <input type="hidden" name="decision" value="skip">
                                <button type="submit" class="km-cta-secondary">{{ __('kmatch_discover.skip') }}</button>
                            </form>
                            <form method="POST" action="{{ route('kmatch.decide', $u) }}">
                                @csrf
                                <input type="hidden" name="decision" value="like">
                                <button type="submit" class="km-cta-primary">{{ __('kmatch_discover.like') }}</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="km-help" style="margin-top:1rem;">{{ __('kmatch_discover.footer') }}</p>
        @endif
    </div>
</x-app-layout>

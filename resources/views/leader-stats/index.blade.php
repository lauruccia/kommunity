<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')

    @php
        $statusPill = ['active' => 'kx-pill-green', 'new' => 'kx-pill-teal', 'slowing' => 'kx-pill-amber', 'stopped' => 'kx-pill-red'];
    @endphp

    <div class="km-shell kx-page">
        @if (! $chapter)
            <div class="kx-head">
                <p class="kx-eyebrow">{{ __('leader_stats.eyebrow') }}</p>
                <h1>{{ __('leader_stats.not_leader_title', ['planet' => $activePlanet?->name ?? '—']) }}</h1>
                <p>{{ __('leader_stats.not_leader_text') }}</p>
            </div>
            <div class="kx-actions">
                @foreach ($chapters as $c)
                    <a href="{{ route('leader-stats.index', ['pianeta' => $c->id]) }}" class="kx-btn">{{ $c->name }} →</a>
                @endforeach
            </div>
        @else
        <div class="kx-head" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:flex-end;justify-content:space-between;">
            <div>
                <p class="kx-eyebrow">{{ __('leader_stats.eyebrow') }}</p>
                <h1>{{ __('leader_stats.title', ['planet' => $chapter->name]) }}</h1>
                <p>{{ __('leader_stats.intro') }}</p>
            </div>
            @if ($chapters->count() > 1)
                <form method="GET" action="{{ route('leader-stats.index') }}" style="min-width:220px;">
                    <input type="hidden" name="vista" value="{{ $filter }}">
                    <label class="kx-label" for="ks-planet">{{ __('leader_stats.planet') }}</label>
                    <select id="ks-planet" name="pianeta" class="kx-select" onchange="this.form.submit()">
                        @foreach ($chapters as $c)
                            <option value="{{ $c->id }}" @selected($c->id === $chapter->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        <div class="kx-kpis">
            <div class="kx-kpi">
                <div class="kx-kpi-value">{{ $kpis['active'] }}<span class="kx-muted" style="font-size:1rem;font-weight:600;"> / {{ $kpis['members'] }}</span></div>
                <div class="kx-kpi-label">{{ __('leader_stats.kpi_active', ['pct' => $kpis['active_pct'], 'days' => $quietDays]) }}</div>
            </div>
            <div class="kx-kpi">
                <div class="kx-kpi-value" style="color:{{ $kpis['recontact'] ? '#fcd34d' : '#fff' }};">{{ $kpis['recontact'] }}</div>
                <div class="kx-kpi-label">{{ __('leader_stats.kpi_recontact') }}</div>
            </div>
            <div class="kx-kpi">
                <div class="kx-kpi-value">{{ $kpis['oto_month'] }}</div>
                <div class="kx-kpi-label">{{ __('leader_stats.kpi_oto') }}</div>
            </div>
            <div class="kx-kpi">
                <div class="kx-kpi-value">{{ $kpis['refs_month'] }}</div>
                <div class="kx-kpi-label">{{ __('leader_stats.kpi_refs') }}</div>
            </div>
        </div>

        <nav class="kx-tabs" aria-label="{{ __('leader_stats.filters') }}">
            <a href="{{ route('leader-stats.index', ['pianeta' => $chapter->id]) }}" class="kx-tab {{ $filter === 'ricontattare' ? 'is-active' : '' }}">📞 {{ __('leader_stats.filter_recontact') }} ({{ $kpis['recontact'] }})</a>
            <a href="{{ route('leader-stats.index', ['pianeta' => $chapter->id, 'vista' => 'tutti']) }}" class="kx-tab {{ $filter === 'tutti' ? 'is-active' : '' }}">👥 {{ __('leader_stats.filter_all') }} ({{ $kpis['members'] }})</a>
        </nav>

        <div class="kx-card" style="padding:.4rem .6rem;">
            @if ($members->isEmpty())
                <div class="kx-empty">
                    <div class="kx-empty-icon">{{ $filter === 'ricontattare' ? '🎉' : '🪐' }}</div>
                    <h2>{{ $filter === 'ricontattare' ? __('leader_stats.empty_recontact') : __('leader_stats.empty_all') }}</h2>
                </div>
            @else
                <div class="kx-table-wrap">
                    <table class="kx-table">
                        <thead>
                            <tr>
                                <th>{{ __('leader_stats.col_member') }}</th>
                                <th>{{ __('leader_stats.col_status') }}</th>
                                <th>{{ __('leader_stats.col_last_action') }}</th>
                                <th>{{ __('leader_stats.col_last_seen') }}</th>
                                <th class="kx-num" title="{{ __('leader_stats.window_hint') }}">1:1</th>
                                <th class="kx-num" title="{{ __('leader_stats.window_hint') }}">{{ __('leader_stats.col_refs') }}</th>
                                <th class="kx-num" title="{{ __('leader_stats.window_hint') }}">{{ __('leader_stats.col_events') }}</th>
                                <th class="kx-num" title="{{ __('leader_stats.window_hint') }}">{{ __('leader_stats.col_chat') }}</th>
                                <th>{{ __('leader_stats.col_actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($members as $m)
                                @php
                                    $av = $m->profile?->displayImageUrl();
                                    $wa = ($m->profile?->whatsapp_number && $m->profile?->allow_whatsapp_contact) ? preg_replace('/\D+/', '', $m->profile->whatsapp_number) : null;
                                    $first = explode(' ', trim($m->user->name))[0];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="kx-row" style="min-width:200px;">
                                            @if ($av)
                                                <img src="{{ $av }}" alt="" class="kx-avatar" style="width:34px;height:34px;">
                                            @else
                                                <span class="kx-avatar" style="width:34px;height:34px;">{{ mb_strtoupper(mb_substr($m->user->name, 0, 1)) }}</span>
                                            @endif
                                            <div style="min-width:0;">
                                                <div style="font-weight:600;">{{ $m->user->name }}</div>
                                                @if ($m->reason)
                                                    <div class="kx-muted kx-small">{{ $m->reason }}</div>
                                                @elseif ($m->profile?->company_name)
                                                    <div class="kx-muted kx-small">{{ $m->profile->company_name }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="kx-pill {{ $statusPill[$m->status] }}">{{ __('leader_stats.status_' . $m->status) }}</span></td>
                                    <td style="white-space:nowrap;">{{ $m->last_action_at ? $m->last_action_at->diffForHumans() : '—' }}</td>
                                    <td style="white-space:nowrap;">{{ $m->last_seen_at ? \Illuminate\Support\Carbon::parse($m->last_seen_at)->diffForHumans() : '—' }}</td>
                                    <td class="kx-num">{{ $m->one_to_ones }}@if ($m->one_to_ones_done)<span class="kx-muted kx-small"> ({{ $m->one_to_ones_done }}✓)</span>@endif</td>
                                    <td class="kx-num">{{ $m->referrals }}</td>
                                    <td class="kx-num">{{ $m->events }}</td>
                                    <td class="kx-num">{{ $m->chat }}</td>
                                    <td>
                                        @if ($m->user->id !== auth()->id())
                                            <div class="kx-actions" style="flex-wrap:nowrap;">
                                                <form method="POST" action="{{ route('conversations.start') }}">
                                                    @csrf
                                                    <input type="hidden" name="recipient_id" value="{{ $m->user->id }}">
                                                    <button type="submit" class="kx-btn kx-btn-sm {{ $m->recontact ? 'kx-btn-primary' : '' }}">✉ {{ __('leader_stats.write') }}</button>
                                                </form>
                                                @if ($wa)
                                                    <a href="https://wa.me/{{ $wa }}?text={{ urlencode(__('leader_stats.wa_text', ['name' => $first, 'planet' => $chapter->name])) }}"
                                                       target="_blank" rel="noopener" class="kx-btn kx-btn-sm">WhatsApp</a>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <p class="kx-muted kx-small" style="margin-top:1rem;line-height:1.6;">
            {{ __('leader_stats.legend', ['quiet' => $quietDays, 'stopped' => $stoppedDays]) }}
        </p>
        @endif
    </div>
</x-app-layout>

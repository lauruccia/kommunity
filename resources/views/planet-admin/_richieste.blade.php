@if ($full)
    <div class="kx-alert kx-alert-warn">{{ __('planet_admin.full_notice', ['occupancy' => $memberCount . ' / ' . $chapter->max_members]) }}</div>
@endif

@if ($applications->isEmpty() && $joinRequests->isEmpty())
    <div class="kx-card kx-empty">
        <div class="kx-empty-icon">✓</div>
        <h2>{{ __('planet_admin.requests_empty') }}</h2>
    </div>
@endif

@if ($applications->isNotEmpty())
    <section class="kx-card">
        <h2>{{ __('planet_admin.applications_title') }} ({{ $applications->count() }})</h2>
        <p class="kx-muted kx-small">{{ __('planet_admin.applications_help') }}</p>
        @foreach ($applications as $a)
            <div class="kpa-item">
                <div class="kpa-main">
                    <strong>{{ $a->name }}</strong>
                    <span class="kx-pill">{{ $a->isCompany() ? __('planet_admin.company') : __('planet_admin.private') }}</span>
                    <div>{{ $a->profession }}</div>
                    <div class="kx-muted kx-small">{{ $a->email }} · {{ $a->phone }}@if ($a->vat_number) · P.IVA {{ $a->vat_number }}@endif</div>
                    <div class="kx-muted kx-small">
                        {{ __('planet_admin.received', ['when' => $a->created_at->diffForHumans()]) }}
                        @if ($a->presenter?->name ?? $a->referrer_name) · {{ __('planet_admin.presented_by', ['name' => $a->presenter?->name ?? $a->referrer_name]) }}@endif
                    </div>
                </div>
                @include('planet-admin._decide', ['route' => 'planet-admin.applications.decide', 'item' => $a, 'isMember' => false])
            </div>
        @endforeach
    </section>
@endif

@if ($joinRequests->isNotEmpty())
    <section class="kx-card">
        <h2>{{ __('planet_admin.waiting_list_title') }} ({{ $joinRequests->count() }})</h2>
        <p class="kx-muted kx-small">{{ __('planet_admin.waiting_list_help') }}</p>
        @foreach ($joinRequests as $r)
            <div class="kpa-item">
                <div class="kpa-main">
                    <strong>{{ $r->user?->name ?? '—' }}</strong>
                    <div>{{ $r->user?->memberProfile?->profession?->name ?? $r->user?->memberProfile?->profession_other }}</div>
                    <div class="kx-small" style="color:#fcd34d;">{{ $r->message }}</div>
                    <div class="kx-muted kx-small">
                        {{ __('planet_admin.received', ['when' => $r->updated_at->diffForHumans()]) }}
                        @if ($r->invitedBy) · {{ __('planet_admin.invited_by', ['name' => $r->invitedBy->name]) }}@endif
                    </div>
                </div>
                @if ($r->user_id !== auth()->id())
                    @include('planet-admin._decide', ['route' => 'planet-admin.requests.decide', 'item' => $r, 'isMember' => in_array($r->user_id, $memberIds)])
                @endif
            </div>
        @endforeach
    </section>
@endif

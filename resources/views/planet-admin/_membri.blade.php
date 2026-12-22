<section class="kx-card">
    <div class="kx-actions" style="margin-bottom:.9rem;align-items:center;">
        <form method="GET" action="{{ route('planet-admin.show', [$chapter, 'membri']) }}" role="search" style="display:flex;gap:.5rem;flex:1 1 280px;">
            <input type="search" name="q" value="{{ $search }}" maxlength="80" class="kx-input" placeholder="{{ __('planet_admin.search_members') }}" aria-label="{{ __('planet_admin.search_members') }}">
            <button type="submit" class="kx-btn kx-btn-sm">{{ __('planet_admin.search') }}</button>
        </form>
        @if (in_array('richieste', $sections, true))
            <a href="{{ route('my.invites', ['pianeta' => $chapter->id]) }}" class="kx-btn kx-btn-sm kx-btn-primary">{{ __('planet_admin.invite') }}</a>
        @endif
        @if ($canRemove)
            <a href="{{ route('planet-admin.members.export', array_filter(['chapter' => $chapter->id, 'q' => $search])) }}" class="kx-btn kx-btn-sm">{{ __('planet_admin.export') }}</a>
        @endif
    </div>
    @if ($search !== '')
        <p class="kx-muted kx-small">{{ trans_choice('planet_admin.search_results', $members->total(), ['n' => $members->total(), 'q' => $search]) }}
            <a href="{{ route('planet-admin.show', [$chapter, 'membri']) }}" style="color:#9ad84a;">{{ __('planet_admin.search_clear') }}</a></p>
    @endif
    @if ($canRoles && $assignable->isEmpty())
        <p class="kx-muted kx-small">{{ __('planet_admin.roles_none') }}</p>
    @endif
    @forelse ($members as $m)
        @php
            $protected = in_array($m->id, $protectedIds, true) || $m->id === auth()->id();
            $roleId = $memberRoles[$m->id] ?? null;
            $canChangeRole = ! $protected && $assignable->isNotEmpty() && (! $roleId || $assignable->contains('id', $roleId));
        @endphp
        <div class="kpa-item">
            <div class="kpa-main">
                <strong>{{ $m->name }}</strong>
                @if (in_array($m->id, $protectedIds, true))<span class="kx-pill kx-pill-green">{{ __('planet_admin.leader_tag') }}</span>@endif
                @if ($roleId && isset($roleNames[$roleId]))<span class="kx-pill kx-pill-teal">{{ $roleNames[$roleId] }}</span>@endif
                <div class="kx-muted kx-small">
                    {{ collect([$m->memberProfile?->profession?->name ?? $m->memberProfile?->profession_other, $m->memberProfile?->company_name])->filter()->implode(' · ') }}
                </div>
                @if ($m->pivot->joined_at)
                    <div class="kx-muted kx-small">{{ __('planet_admin.member_since', ['date' => \Illuminate\Support\Carbon::parse($m->pivot->joined_at)->format('d/m/Y')]) }}</div>
                @endif
            </div>
            @if ($m->memberOnepage)
                <a href="{{ route('members.show', $m->memberOnepage->slug) }}" class="kx-btn kx-btn-sm">{{ __('planet_admin.open') }}</a>
            @endif
            @if ($canChangeRole)
                <details>
                    <summary class="kx-btn kx-btn-sm">{{ __('planet_admin.role') }}</summary>
                    <form method="POST" action="{{ route('planet-admin.members.role', [$chapter, $m]) }}" class="kpa-reason">
                        @csrf
                        @method('PATCH')
                        <label class="kx-label" for="role-{{ $m->id }}" style="margin:0;">{{ __('planet_admin.role_label', ['name' => $m->name]) }}</label>
                        <select id="role-{{ $m->id }}" name="role_id" class="kx-select">
                            <option value="">{{ __('planet_admin.role_none') }}</option>
                            @foreach ($assignable as $role)
                                <option value="{{ $role->id }}" @selected($role->id === $roleId)>{{ $role->name }}</option>
                            @endforeach
                        </select>
                        <span class="kx-muted kx-small">{{ __('planet_admin.role_help') }}</span>
                        <div><button type="submit" class="kx-btn kx-btn-sm kx-btn-primary">{{ __('planet_admin.save') }}</button></div>
                    </form>
                </details>
            @endif
            @if ($canRemove && ! $protected)
                <details>
                    <summary class="kx-btn kx-btn-sm kx-btn-danger">{{ __('planet_admin.remove') }}</summary>
                    <form method="POST" action="{{ route('planet-admin.members.remove', [$chapter, $m]) }}" class="kpa-reason">
                        @csrf
                        @method('DELETE')
                        <span class="kx-small">{{ __('planet_admin.remove_confirm', ['name' => $m->name]) }}</span>
                        <label class="kx-label" for="remove-{{ $m->id }}" style="margin:0;">{{ __('planet_admin.reason_label') }}</label>
                        <textarea id="remove-{{ $m->id }}" name="reason" rows="2" maxlength="500" class="kx-textarea"></textarea>
                        <span class="kx-muted kx-small">{{ __('planet_admin.reason_help') }}</span>
                        <div><button type="submit" class="kx-btn kx-btn-sm kx-btn-danger">{{ __('planet_admin.remove') }}</button></div>
                    </form>
                </details>
            @endif
        </div>
    @empty
        <p class="kx-muted">{{ __('planet_admin.members_empty') }}</p>
    @endforelse
    {{ $members->links() }}
</section>

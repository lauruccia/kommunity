<section class="kx-card">
    <div class="kx-actions" style="margin-bottom:.5rem;">
        <a href="{{ route('my.invites') }}" class="kx-btn kx-btn-sm kx-btn-primary">{{ __('planet_admin.invite') }}</a>
    </div>
    @forelse ($members as $m)
        <div class="kpa-item">
            <div class="kpa-main">
                <strong>{{ $m->name }}</strong>
                @if (in_array($m->id, $protectedIds, true))<span class="kx-pill kx-pill-green">{{ __('planet_admin.leader_tag') }}</span>@endif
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
            @if ($m->id !== auth()->id() && ! in_array($m->id, $protectedIds, true))
                <form method="POST" action="{{ route('planet-admin.members.remove', [$chapter, $m]) }}"
                      onsubmit="return confirm(@js(__('planet_admin.remove_confirm', ['name' => $m->name])))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="kx-btn kx-btn-sm kx-btn-danger">{{ __('planet_admin.remove') }}</button>
                </form>
            @endif
        </div>
    @empty
        <p class="kx-muted">{{ __('planet_admin.members_empty') }}</p>
    @endforelse
    {{ $members->links() }}
</section>

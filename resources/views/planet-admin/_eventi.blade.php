<section class="kx-card">
    <div class="kx-actions" style="margin-bottom:.5rem;">
        <a href="{{ route('events.index', ['crea' => $chapter->id]) }}" class="kx-btn kx-btn-sm kx-btn-primary">{{ __('planet_admin.new_event') }}</a>
    </div>
    @forelse ($events as $e)
        @php
            $cancelled = $e->status === 'cancelled';
            $past = ($e->ends_at ?? $e->starts_at)->isPast();
            [$pill, $label] = match (true) {
                $cancelled => ['kx-pill-red', 'cancelled'],
                ! $e->is_published => ['kx-pill-amber', 'draft'],
                $past => ['', 'past'],
                default => ['kx-pill-green', 'published'],
            };
        @endphp
        <div class="kpa-item">
            <div class="kpa-main">
                <strong>{{ $e->title }}</strong> <span class="kx-pill {{ $pill }}">{{ __('planet_admin.' . $label) }}</span>
                <div class="kx-muted kx-small">{{ $e->starts_at->format('d/m/Y H:i') }}@if ($e->location) · {{ $e->location }}@endif · {{ trans_choice('planet_admin.attending', $e->attending_registrations_count, ['n' => $e->attending_registrations_count]) }}{{ $e->capacity ? ' / ' . $e->capacity : '' }}</div>
            </div>
            @if ($e->is_published)
                <a href="{{ route('events.show', $e) }}" class="kx-btn kx-btn-sm">{{ __('planet_admin.open') }}</a>
            @endif
            <a href="{{ route('events.edit', $e) }}" class="kx-btn kx-btn-sm">{{ __('planet_admin.edit') }}</a>
            @if (! $cancelled && ! $past)
                <form method="POST" action="{{ route('events.cancel', $e) }}" onsubmit="return confirm(@js(__('planet_admin.cancel_event_confirm')))">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="kx-btn kx-btn-sm kx-btn-danger">{{ __('planet_admin.cancel_event') }}</button>
                </form>
            @endif
        </div>
    @empty
        <p class="kx-muted">{{ __('planet_admin.events_empty') }}</p>
    @endforelse
    {{ $events->links() }}
</section>

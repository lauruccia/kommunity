<section class="kx-card">
    <h2>{{ __('planet_admin.log_title') }}</h2>
    @forelse ($logs as $log)
        <div class="kpa-item">
            <div class="kpa-main">
                {{ $log->sentence() }}
                @if ($log->note)<div class="kx-small" style="color:#fcd34d;">{{ $log->note }}</div>@endif
                <div class="kx-muted kx-small">{{ $log->created_at?->format('d/m/Y H:i') }}</div>
            </div>
        </div>
    @empty
        <p class="kx-muted">{{ __('planet_admin.log_empty') }}</p>
    @endforelse
    {{ $logs->links() }}
</section>

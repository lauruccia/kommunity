<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>

        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_extra.tables_title') }}</h1>
            <p>{{ __('kmatch_extra.tables_intro') }}</p>
        </div>

        @forelse ($upcoming as $table)
            @php $mine = $table->members->firstWhere('user_id', $uid); @endphp
            <section class="km-dark-card km-box" style="margin-bottom:1rem;">
                <h2>🍽️ {{ ucfirst($table->scheduled_at->translatedFormat('l j F Y, H:i')) }}</h2>
                <div style="display:grid;gap:.6rem;margin:.6rem 0 1rem;">
                    @foreach ($table->members as $m)
                        <div style="display:flex;align-items:center;gap:.6rem;">
                            @include('kmatch._avatar', ['user' => $m->user])
                            <div style="flex:1;min-width:0;">
                                <strong style="color:var(--km-text);">{{ $m->user?->name }}</strong>
                                <span class="km-muted" style="font-size:.85rem;"> · {{ $m->user?->memberProfile?->professions->pluck('name')->take(2)->join(', ') }}</span>
                            </div>
                            <span class="km-badge">{{ __('kmatch_extra.table_status_' . $m->status) }}</span>
                        </div>
                    @endforeach
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;">
                    @if ($mine?->status !== \App\Models\KMatchTableMember::DECLINED)
                        <a href="{{ $table->meeting_link }}" target="_blank" rel="noopener" class="km-cta-primary">{{ __('kmatch_extra.table_join') }}</a>
                    @endif
                    @if ($mine?->status !== \App\Models\KMatchTableMember::CONFIRMED)
                        <form method="POST" action="{{ route('kmatch.tables.respond', $table) }}">@csrf
                            <input type="hidden" name="status" value="confirmed">
                            <button type="submit" class="km-cta-secondary">{{ __('kmatch_extra.table_confirm') }}</button>
                        </form>
                    @endif
                    @if ($mine?->status !== \App\Models\KMatchTableMember::DECLINED)
                        <form method="POST" action="{{ route('kmatch.tables.respond', $table) }}">@csrf
                            <input type="hidden" name="status" value="declined">
                            <button type="submit" class="km-cta-secondary">{{ __('kmatch_extra.table_decline') }}</button>
                        </form>
                    @endif
                </div>
                <p class="km-help" style="margin-top:.8rem;">{{ __('kmatch_extra.table_tips') }}</p>
            </section>
        @empty
            <div class="km-dark-panel km-empty">
                <div class="km-empty-icon">🍽️</div>
                <h2>{{ __('kmatch_extra.tables_empty_title') }}</h2>
                <p>{{ __('kmatch_extra.tables_empty_body') }}</p>
                <a href="{{ route('profile.notifications.edit') }}" class="km-cta-secondary">{{ __('kmatch.prefs_link') }}</a>
            </div>
        @endforelse

        @if ($past->isNotEmpty())
            <p class="km-section-title" style="margin-top:1.4rem;">{{ __('kmatch.past_section') }}</p>
            <div class="km-dark-card km-box">
                <ul style="margin:0;padding:0;list-style:none;display:grid;gap:.5rem;">
                    @foreach ($past as $table)
                        <li>{{ $table->scheduled_at->translatedFormat('j F Y') }} · {{ $table->members->where('user_id', '!=', $uid)->map(fn ($m) => $m->user?->name)->join(', ') }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-app-layout>

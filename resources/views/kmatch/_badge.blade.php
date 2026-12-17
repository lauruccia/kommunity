{{-- Badge affidabilità K-Match. Parametro: $level (new|good|high) --}}
@php
    $kmBadgeColor = ['high' => '#8bc53f', 'good' => '#2dd4bf', 'new' => '#94a3b8'][$level] ?? '#94a3b8';
@endphp
<span title="{{ __('kmatch_guide.badge_title') }}" style="display:inline-flex;align-items:center;gap:.3rem;padding:.15rem .6rem;border-radius:999px;border:1px solid {{ $kmBadgeColor }};color:{{ $kmBadgeColor }};font-size:.75rem;font-weight:600;line-height:1.4;white-space:nowrap;">
    <span aria-hidden="true">{{ $level === 'new' ? '✦' : '✓' }}</span>{{ __('kmatch_guide.level_' . $level) }}
</span>

@php
    $kmAvatar = $user?->memberProfile?->displayImageUrl();
    $kmInitial = mb_strtoupper(mb_substr(trim((string) $user?->name), 0, 1));
@endphp
@if ($kmAvatar)
    <img src="{{ $kmAvatar }}" alt="" class="km-avatar {{ $size ?? '' }}" loading="lazy">
@else
    <span class="km-avatar {{ $size ?? '' }}" aria-hidden="true">{{ $kmInitial }}</span>
@endif

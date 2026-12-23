{{-- Nome, professione e zona: mai i recapiti --}}
@php
    $kp = $person->memberProfile;
    $kpAbout = collect([$kp?->professions->first()?->name ?? $kp?->profession_other, $kp?->city?->name ?? $kp?->region?->name])->filter()->join(' · ');
@endphp
<div style="display:flex;align-items:center;gap:.7rem;min-width:0;">
    @include('kmatch._avatar', ['user' => $person])
    <div style="min-width:0;">
        @if ($person->memberOnepage?->slug)
            <a href="{{ route('members.show', $person->memberOnepage->slug) }}" style="color:var(--km-text);font-weight:700;">{{ $person->name }}</a>
        @else
            <strong style="color:var(--km-text);">{{ $person->name }}</strong>
        @endif
        <div class="km-muted" style="font-size:.86rem;margin:0;">{{ $kpAbout }}</div>
    </div>
</div>

{{-- Pulsanti accetta / non accettare. $isMember: già nel Pianeta, solo la professione è oltre il limite --}}
<form method="POST" action="{{ route($route, [$chapter, $item, 'accetta']) }}">
    @csrf
    <button type="submit" class="kx-btn kx-btn-sm kx-btn-primary">{{ $isMember ? __('planet_admin.confirm_stay') : __('planet_admin.accept') }}</button>
</form>
@if (! $isMember || in_array('membri', $sections, true))
    <details>
        <summary class="kx-btn kx-btn-sm">{{ $isMember ? __('planet_admin.remove') : __('planet_admin.reject') }}</summary>
        <form method="POST" action="{{ route($route, [$chapter, $item, 'rifiuta']) }}" class="kpa-reason">
            @csrf
            <label class="kx-label" for="reason-{{ class_basename($item) }}-{{ $item->id }}" style="margin:0;">{{ __('planet_admin.reason_label') }}</label>
            <textarea id="reason-{{ class_basename($item) }}-{{ $item->id }}" name="reason" rows="2" maxlength="500" class="kx-textarea"></textarea>
            <span class="kx-muted kx-small">{{ __('planet_admin.reason_help') }}</span>
            <div><button type="submit" class="kx-btn kx-btn-sm kx-btn-danger">{{ __('planet_admin.reject_confirm') }}</button></div>
        </form>
    </details>
@endif

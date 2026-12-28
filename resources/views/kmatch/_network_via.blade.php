{{-- $via: id => nome di chi può presentare la persona --}}
{{ __('kmatch_network.reach_via') }} <strong style="color:var(--km-text);">{{ implode(', ', array_slice($via, 0, 3)) }}{{ count($via) > 3 ? ' +' . (count($via) - 3) : '' }}</strong>

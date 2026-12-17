<x-mail::message :unsubscribe-url="$kmUnsubscribeUrl ?? null" :prefs-url="$kmPrefsUrl ?? null">
{{-- Greeting --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
@if ($level === 'error')
# {{ __('email_prefs.mail_whoops') }}
@else
# {{ __('email_prefs.mail_hello') }}
@endif
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
{{ __('email_prefs.mail_regards') }}<br>
Kommunity
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
{{ __('email_prefs.mail_trouble', ['actionText' => $actionText]) }} <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>

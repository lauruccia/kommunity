<x-mail::message :unsubscribe-url="$kmUnsubscribeUrl ?? null" :prefs-url="$kmPrefsUrl ?? null">
# {{ $greeting }}

{{ __('kmatch_rhythm.mail_line', ['date' => $date]) }}

{{ __('kmatch_rhythm.mail_choice') }}

<x-mail::button :url="route('kmatch.rhythm', ['scelta' => 'di-piu'])" color="primary">
{{ __('kmatch_rhythm.more') }}
</x-mail::button>

<x-mail::button :url="route('kmatch.rhythm', ['scelta' => 'pausa'])" color="primary">
{{ __('kmatch_rhythm.pause') }}
</x-mail::button>

{{ __('kmatch_rhythm.mail_confirm') }}

{{ __('kmatch.mail_salutation') }}
</x-mail::message>

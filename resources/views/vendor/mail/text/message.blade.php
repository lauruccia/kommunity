@props(['unsubscribeUrl' => null, 'prefsUrl' => null])
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            © {{ date('Y') }} Kommunity
@if ($prefsUrl)
            {{ __('email_prefs.footer_manage') }}: {{ $prefsUrl }}
@endif
@if ($unsubscribeUrl)
            {{ __('email_prefs.footer_unsubscribe') }}: {{ $unsubscribeUrl }}
@endif
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>

{{-- Link scaduto, chiuso o già usato per iscriversi: nessun nome, chi apre potrebbe non essere la persona invitata --}}
<x-guest-layout>
    @include('gift-guest._style')
    <div class="eg gg">
        @if (session('success')) <div class="eg-ok" role="status">{{ session('success') }}</div> @endif
        <h1>{{ __($joined ? 'gift_guest.joined_title' : 'gift_guest.closed_title') }}</h1>
        <div class="eg-text">{{ __($joined ? 'gift_guest.joined_text' : 'gift_guest.closed_text') }}</div>
        @if ($joined) <a href="{{ route('login') }}" class="eg-btn">{{ __('gift_guest.login') }}</a> @endif
    </div>
</x-guest-layout>

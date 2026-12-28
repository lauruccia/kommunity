<x-guest-layout>
    @include('gift-guest._style')
    <div class="eg gg">
        @if (session('gift_stopped'))
            <h1>{{ __('gift_guest.stopped_title') }}</h1>
            <div class="eg-text">{{ __('gift_guest.stopped_text') }}</div>
        @else
            <h1>{{ __('gift_guest.stop_title') }}</h1>
            <div class="eg-text">{{ __('gift_guest.stop_text') }}</div>
            <form method="POST" action="{{ route('gift-guest.stop.store', $gift->token) }}">
                @csrf
                <button type="submit" class="eg-btn">{{ __('gift_guest.stop_cta') }}</button>
            </form>
        @endif
    </div>
</x-guest-layout>

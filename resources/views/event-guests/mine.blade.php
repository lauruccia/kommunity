{{-- Pagina personale dell'ospite, raggiunta dal collegamento nell'email --}}
<x-guest-layout>
    @include('event-guests._style')
    @php
        $upcoming = \App\Services\EventGuests::isUpcoming($event);
        $cancelled = $event->status === 'cancelled';
    @endphp
    <div class="eg">
        <span class="eg-eyebrow">{{ __('event_guests.mine_hello', ['name' => $guest->firstName()]) }}</span>
        <h1>{{ $event->title }}</h1>
        @include('event-guests._facts')

        @if ($cancelled)
            <div class="eg-err">{{ __('event_guests.mine_cancelled') }}</div>
        @elseif ($upcoming)
            <div class="eg-ok">{{ __('event_guests.mine_confirmed') }}</div>
            @if ($event->meeting_url)
                <a href="{{ $event->meeting_url }}" class="eg-btn" rel="noopener">{{ __('event_guests.mine_open_link') }}</a>
            @endif
            <form method="POST" action="{{ route('event-guests.leave', $guest->token) }}" class="eg-box">
                @csrf
                @method('DELETE')
                <div class="eg-small">{{ __('event_guests.mine_leave_text') }}</div>
                <button type="submit" class="eg-btn eg-btn-plain" style="margin-top:.7rem;">{{ __('event_guests.mine_leave_cta') }}</button>
            </form>
        @else
            @if ($event->meeting_url && $event->starts_at->gt(now()->subHours(4)))
                <a href="{{ $event->meeting_url }}" class="eg-btn" rel="noopener">{{ __('event_guests.mine_open_link') }}</a>
            @endif
            <div class="eg-box">
                @if ($canApply)
                    <h2>{{ __('event_guests.mine_after_title') }}</h2>
                    <div class="eg-text" style="margin-top:.4rem;">{{ __('event_guests.apply_intro') }}</div>
                    <a href="{{ route('event-guests.apply', $guest->token) }}" class="eg-btn">{{ __('event_guests.mail_after_cta') }}</a>
                @else
                    <div class="eg-ok">{{ __('event_guests.mine_already') }}</div>
                @endif
            </div>
        @endif
    </div>
</x-guest-layout>

<div class="eg-facts">
    <span>🗓 {{ $event->starts_at->locale(app()->getLocale())->translatedFormat('l j F Y, H:i') }}</span>
    @if (filled($event->location))<span>📍 {{ $event->location }}</span>@endif
    @if ($event->meeting_url && blank($event->location))<span>💻 {{ __('event_guests.online') }}</span>@endif
</div>

{{-- Ospiti non iscritti (flag event_guests). Tutti i membri: il proprio invito. Chi gestisce: apertura ed elenco. --}}
@if (\App\Services\EventGuests::enabled())
    @php
        $egOpen = \App\Services\EventGuests::isOpen($event);
        $egUpcoming = \App\Services\EventGuests::isUpcoming($event);
        $egGuests = $canManageEvent ? $event->guests()->with('inviter:id,name')->orderBy('name')->get() : collect();
        $egLink = $egOpen ? \App\Services\EventGuests::link($event, auth()->user()) : null;
        $egMessage = $egOpen ? __('event_guests.share_message', [
            'event' => $event->title,
            'when'  => $event->starts_at->locale(app()->getLocale())->translatedFormat('l j F, H:i'),
            'link'  => $egLink,
        ]) : null;
        $egBtn = 'display:block;width:100%;border-radius:999px;padding:.75rem 1rem;text-align:center;font-weight:700;font-size:.9rem;cursor:pointer;text-decoration:none;';
        $egPlain = $egBtn . 'background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.2);color:#f1f5f9;';
    @endphp
    @if ($egOpen || ($canManageEvent && ($egUpcoming || $egGuests->isNotEmpty())))
        <div class="km-portal-panel p-6" id="ospiti" style="scroll-margin-top:6rem;">
            <p class="text-xs uppercase tracking-[0.24em] text-white/60">{{ __('event_guests.box_title') }}</p>
            @if ($egOpen && \App\Services\EventGuests::isFull($event))
                <p style="margin:.7rem 0 0;font-size:.9rem;color:rgba(255,255,255,.78);line-height:1.5;">{{ __('event_guests.full') }}</p>
            @elseif ($egOpen)
                <p style="margin:.7rem 0 0;font-size:.9rem;color:rgba(255,255,255,.78);line-height:1.5;">{{ __('event_guests.box_text') }}</p>
                <textarea id="eg-message" readonly rows="6" aria-label="{{ __('event_guests.box_message') }}"
                    style="width:100%;box-sizing:border-box;margin-top:.8rem;border-radius:.8rem;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);color:#f1f5f9;padding:.75rem;font-size:16px;line-height:1.45;">{{ $egMessage }}</textarea>
                <div style="display:grid;gap:.5rem;margin-top:.6rem;">
                    <a href="https://wa.me/?text={{ rawurlencode($egMessage) }}" target="_blank" rel="noopener" style="{{ $egBtn }}background:#8bc53f;color:#020b12;">{{ __('event_guests.box_whatsapp') }}</a>
                    <button type="button" id="eg-copy" data-done="{{ __('event_guests.box_copied') }}" style="{{ $egPlain }}">{{ __('event_guests.box_copy') }}</button>
                </div>
                <script>
                    document.getElementById('eg-copy').addEventListener('click', function () {
                        var button = this, text = document.getElementById('eg-message');
                        var done = function () { button.textContent = button.dataset.done; };
                        var old = function () { text.select(); document.execCommand('copy'); done(); };
                        navigator.clipboard ? navigator.clipboard.writeText(text.value).then(done, old) : old();
                    });
                </script>
            @endif

            @if ($canManageEvent)
                @if ($egUpcoming)
                    <form method="POST" action="{{ route('events.guests.toggle', $event) }}" style="margin-top:1rem;">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="open" value="{{ $event->guests_open ? 0 : 1 }}">
                        @unless ($event->guests_open)
                            <p style="margin:0 0 .7rem;font-size:.9rem;color:rgba(255,255,255,.78);line-height:1.5;">{{ __('event_guests.manage_closed_text') }}</p>
                        @endunless
                        <button type="submit" style="{{ $egPlain }}">{{ __($event->guests_open ? 'event_guests.manage_close' : 'event_guests.manage_open') }}</button>
                    </form>
                @endif
                @if ($egGuests->isNotEmpty())
                    <p style="margin:1.2rem 0 0;font-weight:700;color:#f1f5f9;">{{ trans_choice('event_guests.manage_count', $egGuests->count(), ['count' => $egGuests->count()]) }}</p>
                    @foreach ($egGuests as $guest)
                        <div style="margin-top:.8rem;padding-top:.8rem;border-top:1px solid rgba(255,255,255,.12);font-size:.88rem;color:rgba(255,255,255,.78);line-height:1.5;overflow-wrap:anywhere;">
                            <strong style="color:#f1f5f9;">{{ $guest->name }}</strong><br>
                            {{ $guest->profession }}<br>
                            {{ $guest->email }}
                            @if ($guest->inviter)<br>{{ __('event_guests.manage_invited_by', ['name' => $guest->inviter->name]) }}@endif
                            @if ($guest->membership_application_id)<br><span style="color:#b6e27a;">{{ __('event_guests.manage_applied') }}</span>@endif
                            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.5rem;">
                                @if ($event->starts_at->lt(now()->addHours(2)))
                                    <form method="POST" action="{{ route('events.guests.attended', [$event, $guest]) }}">
                                        @csrf
                                        <button type="submit" aria-pressed="{{ $guest->attended_at ? 'true' : 'false' }}"
                                            style="border-radius:999px;padding:.45rem .9rem;font-weight:700;font-size:.82rem;cursor:pointer;border:1px solid #8bc53f;{{ $guest->attended_at ? 'background:#8bc53f;color:#020b12;' : 'background:transparent;color:#b6e27a;' }}">{{ $guest->attended_at ? '✓ ' : '' }}{{ __('event_guests.manage_attended') }}</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('events.guests.destroy', [$event, $guest]) }}" onsubmit="return confirm(@js(__('event_guests.manage_remove_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" style="border-radius:999px;padding:.45rem .9rem;font-weight:700;font-size:.82rem;cursor:pointer;background:transparent;border:1px solid rgba(255,255,255,.2);color:rgba(255,255,255,.75);">{{ __('event_guests.manage_remove') }}</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                    @if (! $egUpcoming && $event->status !== 'cancelled')
                        <p style="margin:1rem 0 0;font-size:.82rem;color:rgba(255,255,255,.65);line-height:1.5;">{{ __('event_guests.manage_after_note') }}</p>
                    @endif
                @endif
            @endif
        </div>
    @endif
@endif

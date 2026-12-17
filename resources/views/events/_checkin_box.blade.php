{{-- Check-in con QR (flag event_checkin). Variabili: $event, $currentRegistration --}}
@if (\App\Services\EventCheckin::enabled() && $event->status !== 'cancelled')
    @php
        $kcCanManage = \App\Services\EventCheckin::canManage(auth()->user(), $event);
        $kcOpen = \App\Services\EventCheckin::isOpen($event);
        $kcChecked = $currentRegistration?->checked_in_at;
    @endphp
    @if ($kcCanManage || $kcChecked || $kcOpen)
        <div class="km-portal-panel p-6">
            <p class="text-xs uppercase tracking-[0.24em] text-white/60">{{ __('checkin.box_title') }}</p>
            @if ($kcChecked)
                <p style="margin:.7rem 0 0;font-weight:700;color:#b6e27a;">✓ {{ __('checkin.box_present', ['time' => $kcChecked->format('H:i')]) }}</p>
            @elseif ($kcOpen)
                <p style="margin:.7rem 0 0;font-size:.9rem;color:rgba(255,255,255,.78);line-height:1.5;">📷 {{ __('checkin.box_scan') }}</p>
            @endif
            @if ($kcCanManage)
                <a href="{{ route('events.checkin', $event) }}"
                   style="display:block;margin-top:1rem;border-radius:999px;padding:.75rem 1rem;text-align:center;font-weight:700;font-size:.9rem;background:#8bc53f;color:#020b12;text-decoration:none;">
                    {{ __('checkin.box_manage') }}
                </a>
            @endif
        </div>
    @endif
@endif

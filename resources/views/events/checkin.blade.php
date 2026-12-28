<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')

    <style>
        .kc-qrbox { background: #fff; border-radius: 24px; padding: 1.2rem; max-width: 420px; margin: 0 auto; text-align: center; color: #020b12; }
        .kc-qrbox svg { width: 100%; height: auto; display: block; }
        .kc-qrbox p { margin: .7rem 0 0; font-size: .85rem; color: #475569; }
        .kc-count { font-size: 2.6rem; font-weight: 800; color: #b6e27a; line-height: 1; }
        .kc-full .kc-qrbox { max-width: min(92vw, 78vh); }
        .kc-full { position: fixed; inset: 0; z-index: 90; background: #020b12; display: none; flex-direction: column; align-items: center; justify-content: center; padding: 1rem; gap: 1rem; }
        .kc-full.is-open { display: flex; }
        .kc-full h2 { color: #fff; font-size: clamp(1.2rem, 3vw, 2rem); margin: 0; text-align: center; }
    </style>

    <div class="km-shell kx-page">
        <a href="{{ route('events.show', $event) }}" class="kx-back">← {{ $event->title }}</a>
        <div class="kx-head">
            <p class="kx-eyebrow">{{ __('checkin.eyebrow') }}</p>
            <h1>{{ __('checkin.manage_title') }}</h1>
            <p>{{ __('checkin.manage_intro') }}</p>
        </div>

        <div class="kx-grid kx-grid-side">
            <div class="kx-card">
                @if ($isOpen)
                    <div class="kc-qrbox" id="kc-qr">
                        <div id="kc-qr-svg">{!! $svg !!}</div>
                        <p>{{ __('checkin.scan_hint') }}</p>
                    </div>
                    <p class="kx-muted kx-small" style="text-align:center;margin:.8rem 0 0;">
                        {{ __('checkin.rotates') }} <span id="kc-next">{{ $nextIn }}</span>s
                    </p>
                    <div class="kx-actions" style="justify-content:center;margin-top:1rem;">
                        <button type="button" class="kx-btn kx-btn-primary" id="kc-open-full">⛶ {{ __('checkin.fullscreen') }}</button>
                    </div>
                @else
                    <div class="kx-empty">
                        <div class="kx-empty-icon">⏱️</div>
                        <h2>{{ __('checkin.closed_title') }}</h2>
                        <p class="kx-muted">{{ __('checkin.closed_text', ['from' => $event->starts_at?->copy()->subMinutes(\App\Services\EventCheckin::OPEN_BEFORE_MINUTES)->translatedFormat('j F Y, H:i')]) }}</p>
                    </div>
                @endif
            </div>

            <div class="kx-card">
                <div class="kx-row" style="justify-content:space-between;margin-bottom:.8rem;">
                    <div>
                        <div class="kc-count"><span id="kc-present">{{ $present }}</span></div>
                        <div class="kx-muted kx-small">{{ __('checkin.present_of', ['total' => $registrations->count()]) }}</div>
                    </div>
                    <a href="{{ route('events.checkin', $event) }}" class="kx-btn kx-btn-sm">↻ {{ __('checkin.refresh') }}</a>
                </div>

                @forelse ($registrations as $r)
                    @continue(! $r->user)
                    <div class="kx-row" style="padding:.55rem 0;border-top:1px solid rgba(255,255,255,.07);">
                        @php $av = $r->user->memberProfile?->displayImageUrl(); @endphp
                        @if ($av)
                            <img src="{{ $av }}" alt="" class="kx-avatar">
                        @else
                            <span class="kx-avatar">{{ mb_strtoupper(mb_substr($r->user->name, 0, 1)) }}</span>
                        @endif
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $r->user->name }}</div>
                            <div class="kx-muted kx-small">
                                @if ($r->checked_in_at)
                                    ✓ {{ $r->checked_in_at->format('H:i') }} · {{ $r->checked_in_by ? __('checkin.by_manual') : __('checkin.by_qr') }}
                                @else
                                    {{ __('checkin.not_yet') }}
                                @endif
                            </div>
                        </div>
                        <form method="POST" action="{{ route('events.checkin.toggle', [$event, $r->user]) }}">
                            @csrf
                            <button type="submit" class="kx-btn kx-btn-sm {{ $r->checked_in_at ? '' : 'kx-btn-primary' }}">
                                {{ $r->checked_in_at ? __('checkin.unmark') : __('checkin.mark') }}
                            </button>
                        </form>
                    </div>
                @empty
                    <p class="kx-muted">{{ __('checkin.no_registrations') }}</p>
                @endforelse
            </div>
        </div>

        <p class="kx-muted kx-small" style="margin-top:1rem;line-height:1.55;">{{ __('checkin.reliability_note') }}</p>
    </div>

    @if ($isOpen)
        <div class="kc-full" id="kc-full" role="dialog" aria-modal="true">
            <h2>{{ $event->title }}</h2>
            <div class="kc-qrbox"><div id="kc-qr-svg-full">{!! $svg !!}</div><p>{{ __('checkin.scan_hint') }}</p></div>
            <button type="button" class="kx-btn" id="kc-close-full">{{ __('checkin.close') }}</button>
        </div>

        <script>
            (function () {
                var url = @json(route('events.checkin.qr', $event));
                var next = {{ (int) $nextIn }};
                var full = document.getElementById('kc-full');
                function refresh() {
                    fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            if (!d.open) { location.reload(); return; }
                            document.getElementById('kc-qr-svg').innerHTML = d.svg;
                            document.getElementById('kc-qr-svg-full').innerHTML = d.svg;
                            document.getElementById('kc-present').textContent = d.present;
                            next = d.next_in;
                        }).catch(function () {});
                }
                setInterval(function () {
                    next--;
                    if (next <= 0) { next = 120; refresh(); }
                    document.getElementById('kc-next').textContent = next;
                }, 1000);
                setInterval(refresh, 20000); // contatore presenti
                document.getElementById('kc-open-full').addEventListener('click', function () {
                    full.classList.add('is-open');
                    if (full.requestFullscreen) full.requestFullscreen().catch(function () {});
                    if (navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { window.kcLock = l; }).catch(function () {});
                });
                document.getElementById('kc-close-full').addEventListener('click', function () {
                    full.classList.remove('is-open');
                    if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
                    if (window.kcLock) { window.kcLock.release(); window.kcLock = null; }
                });
            })();
        </script>
    @endif
</x-app-layout>

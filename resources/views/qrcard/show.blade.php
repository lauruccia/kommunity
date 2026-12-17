<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')

    <style>
        .kq-wrap { max-width: 980px; }
        .kq-card { background: #fff; color: #020b12; border-radius: 26px; padding: 1.6rem 1.4rem 1.3rem; text-align: center; max-width: 380px; margin: 0 auto;
            box-shadow: 0 24px 70px rgba(0,0,0,.45); }
        .kq-card svg { width: 100%; max-width: 300px; height: auto; display: block; margin: 0 auto; }
        .kq-name { font-size: 1.25rem; font-weight: 800; margin: .9rem 0 .15rem; letter-spacing: -.01em; }
        .kq-role { font-size: .9rem; color: #475569; margin: 0; }
        .kq-brand { display: flex; align-items: center; justify-content: center; gap: .4rem; margin-top: .9rem; font-size: .72rem; font-weight: 700; letter-spacing: .18em; text-transform: uppercase; color: #64748b; }
        .kq-brand img { width: 16px; height: 16px; object-fit: contain; }
        .kq-full { position: fixed; inset: 0; z-index: 90; background: #fff; display: none; align-items: center; justify-content: center; flex-direction: column; padding: 1.5rem; }
        .kq-full.is-open { display: flex; }
        .kq-full svg { width: min(86vw, 70vh); height: auto; }
        .kq-full .kq-name { color: #020b12; }
        .kq-full-close { position: absolute; top: 1rem; right: 1rem; border: 0; background: #020b12; color: #fff; border-radius: 999px; padding: .55rem 1rem; font: inherit; font-weight: 700; cursor: pointer; }
        .kq-steps { margin: 0; padding-left: 1.2rem; list-style: decimal; line-height: 1.7; color: rgba(248,250,252,.8); font-size: .92rem; }
        .kq-link { word-break: break-all; font-size: .82rem; color: #b6e27a; }
        @media print {
            body * { visibility: hidden !important; }
            .kq-card, .kq-card * { visibility: visible !important; }
            .kq-card { position: absolute; left: 0; top: 0; box-shadow: none; }
        }
    </style>

    <div class="km-shell kx-page kq-wrap">
        <div class="kx-head">
            <p class="kx-eyebrow">{{ __('qrcard.eyebrow') }}</p>
            <h1>{{ __('qrcard.title') }}</h1>
            <p>{{ __('qrcard.intro') }}</p>
        </div>

        @if (! $svg)
            <div class="kx-card kx-empty">
                <div class="kx-empty-icon">🪪</div>
                <h2>{{ __('qrcard.no_page_title') }}</h2>
                <p class="kx-muted">{{ __('qrcard.no_page_text') }}</p>
                <a href="{{ route('profile.edit') }}" class="kx-btn kx-btn-primary" style="margin-top:.6rem;">{{ __('qrcard.no_page_cta') }}</a>
            </div>
        @else
            <div class="kx-grid kx-grid-2">
                <div>
                    <div class="kq-card" id="kq-card">
                        {!! $svg !!}
                        <p class="kq-name">{{ $user->name }}</p>
                        @if ($profession || $company)
                            <p class="kq-role">{{ collect([$profession, $company])->filter()->join(' · ') }}</p>
                        @endif
                        <div class="kq-brand"><img src="{{ asset('brand/kommunity-mark.png') }}" alt="">Kommunity</div>
                    </div>
                    <div class="kx-actions" style="justify-content:center;margin-top:1rem;">
                        <button type="button" class="kx-btn kx-btn-primary" id="kq-open-full">⛶ {{ __('qrcard.fullscreen') }}</button>
                        <button type="button" class="kx-btn" id="kq-png">⬇ {{ __('qrcard.download_png') }}</button>
                        <a href="{{ route('qrcard.download') }}" class="kx-btn">⬇ {{ __('qrcard.download_svg') }}</a>
                        <button type="button" class="kx-btn" onclick="window.print()">🖨 {{ __('qrcard.print') }}</button>
                    </div>
                </div>

                <div>
                    <div class="kx-card">
                        <h2>{{ __('qrcard.how_title') }}</h2>
                        <ol class="kq-steps">
                            <li>{{ __('qrcard.how_1') }}</li>
                            <li>{{ __('qrcard.how_2') }}</li>
                            <li>{{ __('qrcard.how_3') }}</li>
                        </ol>
                    </div>
                    <div class="kx-card">
                        <h2>{{ __('qrcard.links_title') }}</h2>
                        <p class="kx-muted kx-small" style="margin:0 0 .3rem;">{{ __('qrcard.card_link') }}</p>
                        <p class="kq-link" style="margin:0 0 .8rem;">{{ $cardUrl }}</p>
                        <div class="kx-actions">
                            <a href="{{ $cardUrl }}" target="_blank" rel="noopener" class="kx-btn kx-btn-sm">{{ __('qrcard.open_card') }} ↗</a>
                            <a href="{{ $pageUrl }}" target="_blank" rel="noopener" class="kx-btn kx-btn-sm">{{ __('qrcard.open_page') }} ↗</a>
                            <button type="button" class="kx-btn kx-btn-sm" id="kq-copy" data-url="{{ $cardUrl }}">{{ __('qrcard.copy_link') }}</button>
                        </div>
                        <p class="kx-muted kx-small" id="kq-copied" style="display:none;margin:.6rem 0 0;">✓ {{ __('qrcard.copied') }}</p>
                    </div>
                    <div class="kx-card">
                        <h2>{{ __('qrcard.tip_title') }}</h2>
                        <p class="kx-muted kx-small" style="margin:0;line-height:1.55;">{{ __('qrcard.tip_text') }}</p>
                    </div>
                </div>
            </div>

            <div class="kq-full" id="kq-full" role="dialog" aria-modal="true" aria-label="{{ __('qrcard.title') }}">
                <button type="button" class="kq-full-close" id="kq-close-full">{{ __('qrcard.close') }}</button>
                {!! $svg !!}
                <p class="kq-name">{{ $user->name }}</p>
                @if ($profession)<p class="kq-role">{{ $profession }}</p>@endif
            </div>

            <script>
                (function () {
                    var full = document.getElementById('kq-full');
                    document.getElementById('kq-open-full').addEventListener('click', function () {
                        full.classList.add('is-open');
                        if (full.requestFullscreen) full.requestFullscreen().catch(function () {});
                        // Tiene acceso lo schermo mentre mostri il QR (dove il browser lo consente)
                        if (navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { window.kqLock = l; }).catch(function () {});
                    });
                    function closeFull() {
                        full.classList.remove('is-open');
                        if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
                        if (window.kqLock) { window.kqLock.release(); window.kqLock = null; }
                    }
                    document.getElementById('kq-close-full').addEventListener('click', closeFull);
                    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeFull(); });

                    document.getElementById('kq-copy').addEventListener('click', function () {
                        var url = this.getAttribute('data-url');
                        (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(function () {
                            document.getElementById('kq-copied').style.display = '';
                        }).catch(function () { window.prompt('', url); });
                    });

                    // PNG ad alta risoluzione dal QR in SVG (1024 px), senza librerie esterne
                    document.getElementById('kq-png').addEventListener('click', function () {
                        var svg = document.querySelector('#kq-card svg').cloneNode(true);
                        svg.setAttribute('width', '1024'); svg.setAttribute('height', '1024');
                        var xml = new XMLSerializer().serializeToString(svg);
                        var img = new Image();
                        img.onload = function () {
                            var c = document.createElement('canvas'); c.width = 1024; c.height = 1024;
                            var ctx = c.getContext('2d'); ctx.imageSmoothingEnabled = false;
                            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, 1024, 1024); ctx.drawImage(img, 0, 0, 1024, 1024);
                            var a = document.createElement('a'); a.download = 'kommunity-qr.png'; a.href = c.toDataURL('image/png'); a.click();
                        };
                        img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(xml);
                    });
                })();
            </script>
        @endif
    </div>
</x-app-layout>

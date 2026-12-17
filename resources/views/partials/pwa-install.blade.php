{{--
    App sul telefono (PWA): registra il service worker /app-sw.js e, per chi è loggato,
    mostra l'invito a installare l'app (Android/Chrome: pulsante; iPhone: istruzioni Condividi → Aggiungi a Home).
    Il service worker gestisce anche le notifiche push: sostituisce /sw.js con lo stesso scope "/".
    Stili inline: vanno online con il solo "Update from Remote".
--}}
<script>
    (function () {
        if (!('serviceWorker' in navigator)) return;
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('{{ route('pwa.sw', [], false) }}', { scope: '/' }).catch(function () {});
        });
    })();
</script>

@auth
<style>
    .km-pwa-bar { position: fixed; left: 50%; bottom: 1rem; transform: translateX(-50%); z-index: 70; width: min(560px, calc(100% - 2rem));
        display: none; align-items: center; gap: .85rem; padding: .85rem 1rem; border-radius: 18px;
        background: #0b1a24; border: 1px solid rgba(139,197,63,.35); box-shadow: 0 18px 50px rgba(0,0,0,.45); color: #f8fafc; font-size: .9rem; }
    .km-pwa-bar.is-visible { display: flex; }
    .km-pwa-bar img { width: 44px; height: 44px; border-radius: 12px; flex-shrink: 0; }
    .km-pwa-bar-text { flex: 1; min-width: 0; line-height: 1.35; }
    .km-pwa-bar-text strong { display: block; font-size: .95rem; }
    .km-pwa-bar-text span { color: rgba(248,250,252,.7); font-size: .82rem; }
    .km-pwa-bar-btn { border: 0; border-radius: 999px; padding: .55rem 1rem; font: inherit; font-weight: 700; font-size: .85rem; background: #8bc53f; color: #020b12; cursor: pointer; white-space: nowrap; }
    .km-pwa-bar-close { border: 0; background: none; color: rgba(248,250,252,.55); font-size: 1.4rem; line-height: 1; cursor: pointer; padding: .2rem .3rem; }
    .km-pwa-ios-icon { display: inline-block; width: 15px; height: 15px; vertical-align: -2px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
    @media (max-width: 1023px) { .km-pwa-bar { bottom: 5.2rem; } }
</style>

<div class="km-pwa-bar" id="km-pwa-bar" role="dialog" aria-live="polite" aria-label="{{ __('pwa.install_title') }}">
    <img src="{{ route('pwa.icon', 'icon-192.png') }}" alt="">
    <div class="km-pwa-bar-text">
        <strong>{{ __('pwa.install_title') }}</strong>
        <span id="km-pwa-text-android">{{ __('pwa.install_text') }}</span>
        <span id="km-pwa-text-ios" style="display:none">
            {!! __('pwa.install_ios', ['icon' => '<svg class="km-pwa-ios-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12"/><path d="M8 7l4-4 4 4"/><path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>']) !!}
        </span>
    </div>
    <button type="button" class="km-pwa-bar-btn" id="km-pwa-install" style="display:none">{{ __('pwa.install_button') }}</button>
    <button type="button" class="km-pwa-bar-close" id="km-pwa-close" aria-label="{{ __('pwa.install_later') }}">&times;</button>
</div>

<script>
    (function () {
        var KEY = 'km-pwa-dismissed';
        var bar = document.getElementById('km-pwa-bar');
        if (!bar) return;
        var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        if (standalone) return;
        try {
            var until = parseInt(localStorage.getItem(KEY) || '0', 10);
            if (until && Date.now() < until) return;
        } catch (e) {}

        var deferred = null;
        var ua = navigator.userAgent || '';
        var isIos = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var isSafari = isIos && !/crios|fxios|edgios/i.test(ua);

        function dismiss(days) {
            bar.classList.remove('is-visible');
            try { localStorage.setItem(KEY, String(Date.now() + days * 86400000)); } catch (e) {}
        }

        document.getElementById('km-pwa-close').addEventListener('click', function () { dismiss(30); });

        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferred = e;
            document.getElementById('km-pwa-install').style.display = '';
            setTimeout(function () { bar.classList.add('is-visible'); }, 2500);
        });

        document.getElementById('km-pwa-install').addEventListener('click', function () {
            if (!deferred) return;
            deferred.prompt();
            deferred.userChoice.finally(function () { deferred = null; dismiss(90); });
        });

        window.addEventListener('appinstalled', function () { dismiss(3650); });

        // iPhone/iPad: niente pulsante di sistema, solo le istruzioni (le notifiche su iPhone funzionano solo dall'app installata)
        if (isSafari && window.innerWidth < 1024) {
            document.getElementById('km-pwa-text-android').style.display = 'none';
            document.getElementById('km-pwa-text-ios').style.display = '';
            setTimeout(function () { bar.classList.add('is-visible'); }, 2500);
        }
    })();
</script>
@endauth

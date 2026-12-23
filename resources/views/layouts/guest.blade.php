<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Kommunity') }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|playfair-display:600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
        /* Fix autofill browser: mantiene sfondo scuro del portal anche dopo autofill */
        .km-portal-panel input:-webkit-autofill,
        .km-portal-panel input:-webkit-autofill:hover,
        .km-portal-panel input:-webkit-autofill:focus,
        .km-portal-panel input:-webkit-autofill:active {
            -webkit-box-shadow: 0 0 0 1000px #0a1a27 inset !important;
            -webkit-text-fill-color: #f1f5f9 !important;
            caret-color: #f1f5f9 !important;
            border-color: rgba(255,255,255,.18) !important;
        }
        /* Messaggi di errore leggibili sul pannello scuro */
        .km-portal-panel .text-red-600 { color: #fca5a5; }
        /* Nasconde il pulsante occhio nativo di Edge/Chrome per usare quello custom */
        input::-ms-reveal,
        input::-ms-clear { display: none !important; }
        </style>
    </head>
    <body class="font-sans text-white antialiased km-portal-bg">
        <div class="relative flex min-h-screen w-full flex-col justify-center overflow-hidden px-4 py-10 sm:px-6 lg:px-8">
            <div class="pointer-events-none absolute right-[10%] top-[-9rem] text-[28rem] font-black leading-none text-white/[0.035]">K</div>
            <div class="w-full">
                <a href="/">
                    <div class="km-brand-lockup">
                        <div class="km-brand-mark border-white/15 bg-white/10">
                            <x-application-logo />
                        </div>
                        <div>
                            <div class="text-3xl font-black tracking-[-0.055em] text-white">Kommunity</div>
                            <div class="km-portal-eyebrow text-[10px]">La piattaforma professionale</div>
                        </div>
                    </div>
                </a>
            </div>

            <div class="km-portal-panel mt-8 w-full overflow-hidden px-6 py-6 sm:px-8">
                {{ $slot }}
            </div>
        </div>

        {{-- Cookie banner GDPR (sempre presente, anche su login/register) --}}
        @include('partials.cookie-banner')

        <script>
        // Fix 419 su mobile: se il browser ripristina la pagina dalla
        // back/forward cache (tab riaperta dopo ore), il token CSRF nel form
        // è scaduto e il submit fallirebbe con "Sessione scaduta".
        // Ricarichiamo la pagina dal server per ottenere un token fresco.
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) {
                window.location.reload();
            }
        });
        </script>
    </body>
</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#020b12">
    <title>{{ __('pwa.offline_title') }} · Kommunity</title>
    <style>
        html, body { margin: 0; height: 100%; }
        body { display: flex; align-items: center; justify-content: center; padding: 1.5rem; box-sizing: border-box;
            background: radial-gradient(circle at 30% 10%, rgba(139,197,63,.16), transparent 55%), #020b12;
            color: #f8fafc; font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", sans-serif; text-align: center; }
        .box { max-width: 360px; }
        img { width: 72px; height: 72px; border-radius: 18px; }
        h1 { font-size: 1.35rem; margin: 1.1rem 0 .5rem; }
        p { color: rgba(248,250,252,.7); line-height: 1.55; margin: 0 0 1.4rem; }
        button { border: 0; border-radius: 999px; padding: .8rem 1.6rem; font: inherit; font-weight: 700; background: #8bc53f; color: #020b12; cursor: pointer; }
    </style>
</head>
<body>
    <div class="box">
        <img src="/pwa/icon-192.png" alt="Kommunity">
        <h1>{{ __('pwa.offline_title') }}</h1>
        <p>{{ __('pwa.offline_text') }}</p>
        <button type="button" onclick="location.reload()">{{ __('pwa.offline_retry') }}</button>
    </div>
</body>
</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $data['title'] }} — Kommunity</title>
    <meta name="description" content="{{ $data['subtitle'] }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Kommunity">
    <meta property="og:title" content="{{ $data['name'] }} · {{ $data['title'] }}">
    <meta property="og:description" content="{{ $data['subtitle'] }}">
    <meta property="og:url" content="{{ $pageUrl }}">
    <meta property="og:image" content="{{ $imageUrl }}">
    <meta property="og:image:width" content="{{ \App\Services\ShareSuccess::W }}">
    <meta property="og:image:height" content="{{ \App\Services\ShareSuccess::H }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="robots" content="noindex">
    <link rel="icon" href="/favicon.ico">
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #020b12; color: #f8fafc; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; box-sizing: border-box; }
        .ks-card { max-width: 760px; width: 100%; text-align: center; }
        .ks-card img { width: 100%; height: auto; border-radius: 18px; box-shadow: 0 24px 60px rgba(0,0,0,.45); }
        .ks-card h1 { font-size: 1.5rem; margin: 1.4rem 0 .4rem; }
        .ks-card p { color: rgba(248,250,252,.7); line-height: 1.55; margin: 0 auto 1.4rem; max-width: 52ch; }
        .ks-btn { display: inline-block; background: #8bc53f; color: #020b12; font-weight: 700; padding: .8rem 1.4rem; border-radius: 999px; text-decoration: none; }
    </style>
</head>
<body>
    <main class="ks-card">
        <img src="{{ $imageUrl }}" alt="{{ $data['title'] }}" width="{{ \App\Services\ShareSuccess::W }}" height="{{ \App\Services\ShareSuccess::H }}">
        <h1>{{ $data['emoji'] }} {{ $data['title'] }}</h1>
        <p>{{ __('share.page_text') }}</p>
        <a class="ks-btn" href="{{ url('/') }}">{{ __('share.page_cta') }}</a>
    </main>
</body>
</html>

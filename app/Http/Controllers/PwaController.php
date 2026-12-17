<?php

namespace App\Http\Controllers;

use App\Services\Features;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * App sul telefono (PWA). Manifest, service worker e icone sono serviti da Laravel
 * (non da public/), così vanno online con il solo "Update from Remote" in cPanel,
 * senza "Deploy HEAD".
 */
class PwaController extends Controller
{
    public const ICONS = ['icon-192.png', 'icon-512.png', 'maskable-512.png', 'apple-touch-icon.png', 'badge-96.png'];

    public function manifest(): JsonResponse
    {
        $data = [
            'id' => '/dashboard',
            'name' => 'Kommunity',
            'short_name' => 'Kommunity',
            'description' => __('pwa.manifest_description'),
            'start_url' => '/dashboard?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#020b12',
            'theme_color' => '#020b12',
            'lang' => app()->getLocale(),
            'dir' => 'ltr',
            'categories' => ['business', 'social', 'productivity'],
            'icons' => [
                ['src' => route('pwa.icon', 'icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => route('pwa.icon', 'icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => route('pwa.icon', 'maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('nav.one_to_one'), 'url' => '/one-to-one'],
                ['name' => __('nav.messages'), 'url' => '/conversations'],
                ['name' => __('nav.events'), 'url' => '/events'],
            ],
        ];

        if (Features::enabled('qr_business_card')) {
            $data['shortcuts'][] = ['name' => __('qrcard.nav'), 'url' => '/il-mio-qr'];
        }

        return response()->json($data, 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function serviceWorker(): Response
    {
        $js = file_get_contents(resource_path('pwa/sw.js'));
        $js = str_replace(
            ['__VERSION__', '__OFFLINE_URL__'],
            [substr(md5($js . filemtime(resource_path('views/pwa/offline.blade.php'))), 0, 8), route('pwa.offline', [], false)],
            $js
        );

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    public function icon(string $file): BinaryFileResponse
    {
        abort_unless(in_array($file, self::ICONS, true), 404);

        return response()->file(resource_path('pwa/' . $file), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    public function offline(): View
    {
        return view('pwa.offline');
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\ShareSuccess;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Pagina pubblica e immagine di un successo condiviso su LinkedIn (flag share_success). */
class ShareController extends Controller
{
    public function show(string $type, int $id, int $user, string $sig): View
    {
        $data = $this->resolve($type, $id, $user, $sig);

        return view('share.show', [
            'data' => $data,
            'imageUrl' => ShareSuccess::imageUrl($type, $id, $user),
            'pageUrl' => ShareSuccess::url($type, $id, $user),
        ]);
    }

    public function image(ShareSuccess $share, string $type, int $id, int $user, string $sig): Response
    {
        $data = $this->resolve($type, $id, $user, $sig);
        $file = $share->image($type, $id, $user, $data);

        if ($file === null) {
            // Server senza GD/FreeType: uso il logo come anteprima.
            return response()->file(public_path('brand/kommunity-logo.png'), ['Cache-Control' => 'public, max-age=86400']);
        }

        return response()->file($file, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    private function resolve(string $type, int $id, int $user, string $sig): array
    {
        abort_unless(ShareSuccess::enabled() && in_array($type, ShareSuccess::TYPES, true), 404);
        abort_unless(hash_equals(ShareSuccess::signature($type, $id, $user), $sig), 404);

        $data = app(ShareSuccess::class)->resolve($type, $id, $user);
        abort_if($data === null, 404);

        return $data;
    }
}

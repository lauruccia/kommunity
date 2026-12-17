<?php

namespace App\Http\Controllers;

use App\Models\MemberOnepage;
use App\Services\Features;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Biglietto da visita QR: il QR apre la card pubblica /card/{slug}
 * (salva contatto, WhatsApp, link alla Pagina personale).
 */
class QrCardController extends Controller
{
    public function show(Request $request, QrCodeService $qr): View
    {
        abort_unless(Features::enabled('qr_business_card'), 404);

        $user = $request->user();
        $onepage = MemberOnepage::query()->where('user_id', $user->id)->first();
        $active = $onepage && $onepage->is_active && filled($onepage->slug);

        $cardUrl = $active ? route('card.show', $onepage->slug) : null;
        $pageUrl = $active ? route('members.show', $onepage->slug) : null;
        $svg = $cardUrl ? $qr->svg($cardUrl) : null;

        return view('qrcard.show', [
            'user' => $user,
            'onepage' => $onepage,
            'cardUrl' => $cardUrl,
            'pageUrl' => $pageUrl,
            'svg' => $svg,
            'profession' => $user->memberProfile?->professions()->pluck('name')->first(),
            'company' => $user->memberProfile?->company_name,
        ]);
    }

    /** QR in SVG scaricabile (per stampa su biglietti, badge, roll-up). */
    public function download(Request $request, QrCodeService $qr): Response
    {
        abort_unless(Features::enabled('qr_business_card'), 404);

        $onepage = MemberOnepage::query()->where('user_id', $request->user()->id)->where('is_active', true)->first();
        abort_unless($onepage && filled($onepage->slug), 404);

        return response($qr->svg(route('card.show', $onepage->slug)), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="kommunity-qr-' . $onepage->slug . '.svg"',
        ]);
    }
}

<?php

namespace App\Services\KMatch;

use App\Models\KMatchMissingNeed;
use App\Models\User;
use App\Services\Features;
use Illuminate\Support\Str;

/**
 * "Chi manca in Kommunity" (flag kmatch_missing): le ricerche che non hanno trovato nessuno,
 * per sapere quali professionisti invitare. Chi cercava non viene salvato.
 */
class MissingNeeds
{
    public const FLAG = 'kmatch_missing';

    public static function enabled(): bool
    {
        return NeedFinder::enabled() && Features::enabled(self::FLAG);
    }

    /** La regione si salva solo se la ricerca era limitata a una zona. */
    public function record(User $viewer, string $need, string $mode, string $zone): void
    {
        $need = $this->withoutContacts($need);
        $profile = $viewer->memberProfile;
        $region = $zone === 'all' ? null : ($profile?->city?->region_id ?? $profile?->region_id);
        $key = sha1(implode('|', [Str::slug($need, ' '), $mode, (string) $region]));

        $row = KMatchMissingNeed::query()->createOrFirst(['need_key' => $key], [
            'need' => $need, 'mode' => $mode, 'region_id' => $region, 'last_searched_at' => now(),
        ]);
        if (! $row->wasRecentlyCreated) {
            // Se qualcuno la cerca di nuovo torna tra quelle da guardare
            $row->increment('times', 1, ['last_searched_at' => now(), 'handled_at' => null]);
        }
    }

    /** Email e numeri di telefono scritti nella ricerca non arrivano al team. */
    private function withoutContacts(string $need): string
    {
        return trim((string) preg_replace(['/\S+@\S+/u', '/\+?\d(?:[\s.\/-]?\d){6,}/u'], '…', $need));
    }
}

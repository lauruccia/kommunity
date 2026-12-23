<?php

namespace App\Services\OneToOne;

use App\Enums\OneToOneStatus;
use App\Models\MemberMatch;
use App\Models\OneToOneRequest;
use App\Models\Profession;
use App\Notifications\KMatchText;
use App\Services\Features;
use App\Services\KMatch\KMatchScorer;
use Illuminate\Support\Str;

/**
 * Traccia dell'incontro (feature flag one_to_one_guide, spento di default):
 * chi è l'altra persona, perché vi siete trovati e le domande da fare.
 */
class OneToOneGuide
{
    public const FLAG = 'one_to_one_guide';

    /** Dal momento in cui il 1:1 è confermato fino al proprio feedback. */
    public static function visible(OneToOneRequest $oto, int $userId): bool
    {
        return $oto->status === OneToOneStatus::Accepted
            && ! $oto->completionConfirmedBy($userId)
            && Features::enabled(self::FLAG);
    }

    /** @return array{services:?string, seeks:array<int,string>, clients:array<int,string>, introduces:array<int,string>, reasons:array<int,string>} */
    public function for(OneToOneRequest $oto, int $userId, ?MemberMatch $match): array
    {
        $other = $oto->counterpartFor($userId);
        $profile = $other?->memberProfile?->loadMissing(['professionsOfInterest:id,name', 'companyInterestTypes:id,name']);
        $services = trim(html_entity_decode(strip_tags((string) ($profile?->services ?: $profile?->short_bio)), ENT_QUOTES));

        // Chi ha selezionato (quasi) tutte le professioni non ne cerca una in particolare
        $seeks = $profile?->professionsOfInterest->pluck('name') ?? collect();
        $threshold = Profession::openToAllThreshold(Profession::query()->active()->count());
        if ($threshold !== null && $seeks->count() >= $threshold) {
            $seeks = collect();
        }

        return [
            'services' => $services !== '' ? Str::limit($services, 220) : null,
            'seeks'    => $seeks->take(6)->values()->all(),
            'clients'  => ($profile?->companyInterestTypes->pluck('name') ?? collect())->take(6)->values()->all(),
            'introduces' => KMatchScorer::introduces($profile),
            'reasons'  => $match ? KMatchText::reasons($match, $other?->name) : [],
        ];
    }
}

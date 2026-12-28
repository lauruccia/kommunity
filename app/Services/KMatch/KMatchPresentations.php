<?php

namespace App\Services\KMatch;

use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\KMatchIntroductionNotification;
use App\Services\Features;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Vi presento" (flag kmatch_present): chi conosce due persone propone di farle incontrare.
 * Ognuna delle due risponde per conto suo e il match nasce solo se accettano entrambe.
 * Chi dice di no non viene mai nominato.
 */
class KMatchPresentations
{
    public const FLAG = 'kmatch_present';

    /** Dopo un mese senza risposta la proposta non è più attiva. */
    public const OPEN_DAYS = 30;

    /** Le stesse due persone non vengono riproposte prima di questi giorni. */
    private const REPEAT_DAYS = 90;

    private const MAX_OPEN = 5;

    public function __construct(
        private readonly KMatchService $kmatch,
        private readonly MemberNetwork $network,
    ) {}

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    /**
     * Persone che chi presenta conosce e che ricevono match. Con $for, solo quelle
     * che si possono presentare a quella persona.
     *
     * @return Collection<int,User>
     */
    public function candidates(int $introducerId, ?int $for = null): Collection
    {
        $ids = $this->reachable(array_keys($this->network->known($introducerId)));
        if ($for !== null) {
            if (! in_array($for, $ids, true)) {
                return collect();
            }
            $ids = array_filter($ids, fn (int $id) => $id !== $for && $this->pairIsFree($id, $for));
        }

        return User::query()->whereIn('id', $ids)->with('memberProfile.professions')->orderBy('name')->get();
    }

    /** Perché non si può proporre (chiave di traduzione), null = si può. */
    public function problem(int $introducerId, int $a, int $b): ?string
    {
        if ($a === $b) {
            return 'same';
        }
        $known = $this->network->known($introducerId);
        if (! isset($known[$a], $known[$b]) || count($this->reachable([$a, $b])) !== 2) {
            return 'unknown';
        }
        if (! $this->pairIsFree($a, $b)) {
            return 'taken';
        }
        if (MemberIntroduction::query()->openOffers()->where('introducer_id', $introducerId)->count() >= self::MAX_OPEN) {
            return 'too_many';
        }

        return null;
    }

    /** Per "Regala un incontro" a chi è già membro: non serve che chi presenta li conosca tutti e due sul sito. */
    public function canIntroduce(int $a, int $b): bool
    {
        return self::enabled() && $a !== $b && count($this->reachable([$a, $b])) === 2 && $this->pairIsFree($a, $b);
    }

    /** $bAgrees: la seconda persona ha già detto sì, quindi si chiede solo alla prima. */
    public function offer(int $introducerId, int $a, int $b, string $note, bool $bAgrees = false): MemberIntroduction
    {
        $intro = MemberIntroduction::query()->create([
            'requester_id' => $a, 'target_id' => $b, 'introducer_id' => $introducerId,
            'introducer_note' => $note, 'status' => MemberIntroduction::OFFERED, 'origin' => MemberIntroduction::ORIGIN_OFFER,
            'target_ok_at' => $bAgrees ? now() : null,
        ]);
        foreach ($bAgrees ? [$a] : [$a, $b] as $userId) {
            $this->kmatch->notifyUser($userId, new KMatchIntroductionNotification($intro, 'offer'));
        }

        return $intro;
    }

    /** Risposta di una delle due persone. Restituisce il suo match, se è appena nato. */
    public function answer(MemberIntroduction $intro, int $userId, bool $accept): ?MemberMatch
    {
        [$outcome, $match] = DB::transaction(function () use ($intro, $userId, $accept): array {
            $intro = MemberIntroduction::query()->lockForUpdate()->findOrFail($intro->id);
            if ($intro->status !== MemberIntroduction::OFFERED) {
                return ['closed', null];
            }
            if (! $accept) {
                $intro->update(['status' => MemberIntroduction::DECLINED, 'responded_at' => now()]);

                return ['declined', null];
            }
            $intro->update([$intro->requester_id === $userId ? 'requester_ok_at' : 'target_ok_at' => now()]);
            if (! $intro->requester_ok_at || ! $intro->target_ok_at) {
                return ['waiting', null];
            }

            return ['made', $this->kmatch->acceptIntroduction($intro, $intro->introducer_note)];
        });

        $intro->refresh();
        if ($outcome === 'made') {
            $this->kmatch->notifyUser($intro->introducer_id, new KMatchIntroductionNotification($intro, 'offer_made'));

            return $match
                ? MemberMatch::query()->where('pair_key', $match->pair_key)->where('user_id', $userId)->first()
                : null;
        }
        if ($outcome === 'declined' && ! $intro->isHiddenGift()) {
            // Solo a chi presenta: dirlo a chi aveva accettato equivarrebbe a nominare chi ha rifiutato
            $this->kmatch->notifyUser($intro->introducer_id, new KMatchIntroductionNotification($intro, 'offer_closed'));
        }

        return null;
    }

    /** Non si conoscono, non sono già abbinate e nessuno le ha presentate da poco. */
    private function pairIsFree(int $a, int $b): bool
    {
        return ! $this->network->connected($a, $b)
            && ! MemberMatch::query()->where('pair_key', MemberMatch::pairKey($a, $b))->exists()
            && ! MemberIntroduction::query()
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('requester_id', $a)->where('target_id', $b))
                    ->orWhere(fn ($q) => $q->where('requester_id', $b)->where('target_id', $a)))
                ->where(fn ($q) => $q->where('status', MemberIntroduction::PENDING)
                    ->orWhere(fn ($q) => $q->where('origin', MemberIntroduction::ORIGIN_OFFER)->where('created_at', '>=', now()->subDays(self::REPEAT_DAYS))))
                ->exists();
    }

    /**
     * Solo chi riceve K-Match e può vedere la funzione (se è riservata ad admin o volontari).
     *
     * @param  array<int,int>  $ids
     * @return array<int,int>
     */
    public function reachable(array $ids): array
    {
        foreach (['ai_matching', self::FLAG] as $flag) {
            if (($audience = Features::audienceUserIds($flag)) !== null) {
                $ids = array_intersect($ids, $audience);
            }
        }

        return MemberProfile::query()->whereIn('user_id', $ids)
            ->where('is_active', true)->where('is_visible_in_directory', true)
            ->where('onboarding_completed', true)->where('match_enabled', true)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }
}

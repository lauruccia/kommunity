<?php

namespace App\Services;

use App\Enums\OneToOneStatus;
use App\Models\MemberMatch;
use App\Models\OneToOneRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Le persone che un membro può indicare in una referenza (come professionista o come cliente):
 *  - chi condivide con lui almeno un Pianeta;
 *  - chi ha già incontrato in un one-to-one, anche di un altro Pianeta;
 *  - chi ha conosciuto con K-Match (contattato, prenotato o incontrato), in tutta Italia.
 */
class ReferralContacts
{
    /** @return Collection<int,int> */
    public function idsFor(User $user): Collection
    {
        $me = (int) $user->id;

        return $this->planetMembers($user)
            ->merge($this->metInOneToOne($me))
            ->merge($this->metWithKMatch($me))
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === 0 || $id === $me)
            ->unique()
            ->values();
    }

    private function planetMembers(User $user): Collection
    {
        $planetIds = $user->planets()->pluck('chapters.id');

        if ($planetIds->isEmpty()) {
            return collect();
        }

        return DB::table('chapter_members')
            ->whereIn('chapter_id', $planetIds)
            ->where('status', 'active')
            ->pluck('user_id');
    }

    /** Incontri conclusi, oppure confermati e con data già passata (la doppia conferma non serve). */
    private function metInOneToOne(int $me): Collection
    {
        return OneToOneRequest::query()
            ->where(fn ($q) => $q->where('requester_id', $me)->orWhere('recipient_id', $me))
            ->where(fn ($q) => $q
                ->where('status', OneToOneStatus::Completed->value)
                ->orWhere(fn ($q2) => $q2->where('status', OneToOneStatus::Accepted->value)->where('requested_at', '<=', now())))
            ->get(['requester_id', 'recipient_id'])
            ->map(fn (OneToOneRequest $o) => (int) $o->requester_id === $me ? $o->recipient_id : $o->requester_id);
    }

    private function metWithKMatch(int $me): Collection
    {
        return MemberMatch::query()
            ->whereIn('status', MemberMatch::ENGAGED_STATUSES)
            ->where(fn ($q) => $q->where('user_id', $me)->orWhere('matched_user_id', $me))
            ->get(['user_id', 'matched_user_id'])
            ->map(fn (MemberMatch $m) => (int) $m->user_id === $me ? $m->matched_user_id : $m->user_id);
    }
}

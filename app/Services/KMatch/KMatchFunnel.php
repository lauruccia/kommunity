<?php

namespace App\Services\KMatch;

use App\Enums\OneToOneStatus;
use App\Models\MemberMatch;
use App\Models\OneToOneCommitment;
use App\Models\OneToOneReference;
use App\Models\OneToOneRequest;
use App\Services\Features;
use App\Services\OneToOne\OneToOneCommitments;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Il percorso dei match, contato per coppia: inviati → incontrati → voto da 4 in su
 * → primo passo scritto → primo passo mantenuto. Conta i 1:1 collegati al match e
 * quelli fatti dalla stessa coppia dopo il match.
 */
class KMatchFunnel
{
    /** @return array{sent:int, met:int, good:int, steps:?int, kept:?int} steps e kept null = funzione spenta */
    public function count(?CarbonInterface $since = null): array
    {
        $matches = MemberMatch::query()
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->get(['user_id', 'matched_user_id', 'pair_key', 'status', 'feedback_rating', 'one_to_one_request_id', 'created_at'])
            ->groupBy('pair_key');

        $meetings = $this->meetings($matches);
        $met = $good = [];
        $pairOf = [];
        foreach ($matches as $key => $rows) {
            $ids = $meetings->get($key, collect());
            foreach ($ids as $id) {
                $pairOf[$id] = $key;
            }
            if ($ids->isNotEmpty() || $rows->contains(fn ($m) => $m->status === MemberMatch::STATUS_COMPLETED || $m->feedback_rating !== null)) {
                $met[$key] = true;
            }
            if ($rows->max('feedback_rating') >= 4) {
                $good[$key] = true;
            }
        }
        OneToOneReference::query()->whereIn('one_to_one_request_id', array_keys($pairOf))->where('rating', '>=', 4)
            ->pluck('one_to_one_request_id')->each(function ($id) use (&$good, $pairOf): void {
                $good[$pairOf[$id]] = true;
            });

        $steps = $kept = null;
        if (Features::isOn(OneToOneCommitments::FLAG)) {
            $steps = $kept = [];
            OneToOneCommitment::query()->whereIn('one_to_one_request_id', array_keys($pairOf))
                ->get(['one_to_one_request_id', 'outcome'])
                ->each(function (OneToOneCommitment $c) use (&$steps, &$kept, $pairOf): void {
                    $steps[$pairOf[$c->one_to_one_request_id]] = true;
                    if ($c->isKept()) {
                        $kept[$pairOf[$c->one_to_one_request_id]] = true;
                    }
                });
        }

        return [
            'sent' => $matches->count(), 'met' => count($met), 'good' => count($good),
            'steps' => $steps === null ? null : count($steps), 'kept' => $kept === null ? null : count($kept),
        ];
    }

    /** Primi passi di cui l'altra persona non ha saputo più nulla. @return Collection<int,OneToOneCommitment> */
    public function silent(int $limit = 10): Collection
    {
        if (! Features::isOn(OneToOneCommitments::FLAG)) {
            return collect();
        }

        return OneToOneCommitment::query()->with(['author:id,name', 'recipient:id,name'])
            ->where('outcome', OneToOneCommitment::SILENT)->latest('answered_at')->limit($limit)->get();
    }

    /** @return Collection<string,Collection<int,int>> coppia => id dei 1:1 fatti dopo il match */
    private function meetings(Collection $matches): Collection
    {
        if ($matches->isEmpty()) {
            return collect();
        }

        return OneToOneRequest::query()
            ->where(fn ($q) => $q->where('status', OneToOneStatus::Completed->value)
                ->orWhereNotNull('requester_completed_at')->orWhereNotNull('recipient_completed_at'))
            ->get(['id', 'requester_id', 'recipient_id', 'created_at'])
            ->groupBy(fn ($r) => MemberMatch::pairKey((int) $r->requester_id, (int) $r->recipient_id))
            ->intersectByKeys($matches)
            ->map(fn (Collection $list, string $key) => $list
                ->filter(fn ($r) => $r->created_at >= $matches[$key]->min('created_at') || $matches[$key]->contains('one_to_one_request_id', $r->id))
                ->pluck('id')->values());
    }
}

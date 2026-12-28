<?php

namespace App\Services\KMatch;

use App\Models\KMatchFavor;
use App\Models\MemberIntroduction;
use App\Models\Referral;
use App\Models\User;
use App\Services\Features;
use Illuminate\Support\Collection;

/**
 * "Ricambia il favore" (flag kmatch_favors): chi ha ricevuto una referenza confermata o una
 * presentazione andata bene può presentare a quella persona uno dei propri contatti.
 */
class ReturnFavor
{
    public const FLAG = 'kmatch_favors';

    /** Si ricambia un favore degli ultimi due mesi. */
    private const DAYS = 60;

    /** Chi ha appena fatto qualcosa per quella persona è già pari: niente botta e risposta senza fine. */
    private const EVEN_DAYS = 90;

    /** Quante persone proporre, le più adatte per prime. */
    private const SUGGESTIONS = 6;

    public function __construct(
        private readonly KMatchPresentations $presentations,
        private readonly KMatchService $kmatch,
    ) {}

    public static function enabled(): bool
    {
        return KMatchPresentations::enabled() && Features::enabled(self::FLAG);
    }

    /**
     * Persone a cui si può ricambiare, dal favore più recente.
     *
     * @return Collection<int,array{user:User, kind:string, about:string, date:\Carbon\CarbonInterface}>
     */
    public function owed(int $me): Collection
    {
        $since = now()->subDays(self::DAYS);
        $favors = collect();

        // Confermata = l'incarico è andato a buon fine
        Referral::query()->confirmed()->with('client')->where('recipient_id', $me)->where('sender_id', '!=', $me)
            ->where('updated_at', '>=', $since)->get()
            ->each(function (Referral $r) use ($favors, $since): void {
                $date = $r->client_confirmed_at ?? $r->approved_at ?? $r->created_at;
                if ($date->gte($since)) {
                    $favors->push(['id' => (int) $r->sender_id, 'kind' => 'referral', 'about' => (string) ($r->client?->name ?? $r->title), 'date' => $date]);
                }
            });

        // Andata bene = le due persone si sono incontrate, o ne è nata una referenza
        MemberIntroduction::query()->with(['requester', 'target'])->where('status', MemberIntroduction::ACCEPTED)
            ->where(fn ($q) => $q->where('requester_id', $me)->orWhere('target_id', $me))
            ->where(fn ($q) => $q->where('met_at', '>=', $since)->orWhere('referral_at', '>=', $since))
            ->get()->each(fn (MemberIntroduction $i) => $favors->push(['id' => (int) $i->introducer_id, 'kind' => 'introduction',
                'about' => (string) $i->otherFor($me)?->name, 'date' => collect([$i->met_at, $i->referral_at])->filter()->max()]));

        if ($favors->isEmpty()) {
            return collect();
        }

        $favors = $favors->sortByDesc('date')->unique('id');
        $settled = $this->settledAt($me, $favors->pluck('id')->all());
        $favors = $favors->reject(fn (array $f) => $f['id'] === $me || (isset($settled[$f['id']]) && $settled[$f['id']]->gte($f['date'])));
        $users = User::query()->whereKey($this->presentations->reachable($favors->pluck('id')->all()))
            ->with(['memberProfile.professions', 'memberProfile.professionsOfInterest', 'memberProfile.companyInterestTypes', 'memberProfile.city', 'memberOnepage'])->get()->keyBy('id');

        return $favors->filter(fn (array $f) => $users->has($f['id']))
            ->map(fn (array $f) => ['user' => $users[$f['id']], 'kind' => $f['kind'], 'about' => $f['about'], 'date' => $f['date']])->values();
    }

    /** @return Collection<int,User> i contatti più adatti a questa persona, con l'affinità in `fit` */
    public function suggestions(int $me, int $other): Collection
    {
        $people = $this->presentations->candidates($me, $other)->load('memberProfile.city');
        $scores = $this->kmatch->affinityWith($other, $people->modelKeys());

        return $people->each(fn (User $u) => $u->setAttribute('fit', $scores[$u->id] ?? 0))
            ->sortByDesc('fit')->take(self::SUGGESTIONS)->values();
    }

    public function close(int $me, int $other, string $outcome, ?string $note = null): KMatchFavor
    {
        return KMatchFavor::query()->create(['user_id' => $me, 'other_id' => $other, 'outcome' => $outcome, 'note' => $note]);
    }

    /**
     * Fino a quando sono pari con ciascuna persona: ho risposto qui, l'ho presentata a qualcuno
     * da "Vi presento", oppure poco prima le avevo già fatto io un favore.
     *
     * @param  array<int,int>  $ids
     * @return array<int,\Carbon\CarbonInterface>
     */
    private function settledAt(int $me, array $ids): array
    {
        $last = [];
        $keep = function (int $id, $date) use (&$last): void {
            if (! isset($last[$id]) || $date->gt($last[$id])) {
                $last[$id] = $date;
            }
        };
        KMatchFavor::query()->where('user_id', $me)->whereIn('other_id', $ids)->get()
            ->each(fn (KMatchFavor $f) => $keep((int) $f->other_id, $f->created_at));
        MemberIntroduction::query()->where('introducer_id', $me)
            ->where(fn ($q) => $q->where('origin', MemberIntroduction::ORIGIN_OFFER)->orWhere('status', MemberIntroduction::ACCEPTED))
            ->where(fn ($q) => $q->whereIn('requester_id', $ids)->orWhereIn('target_id', $ids))->get()
            ->each(function (MemberIntroduction $i) use ($keep): void {
                $until = $i->status === MemberIntroduction::ACCEPTED ? $i->created_at->addDays(self::EVEN_DAYS) : $i->created_at;
                $keep((int) $i->requester_id, $until);
                $keep((int) $i->target_id, $until);
            });
        Referral::query()->confirmed()->where('sender_id', $me)->whereIn('recipient_id', $ids)->get(['id', 'recipient_id', 'created_at'])
            ->each(fn (Referral $r) => $keep((int) $r->recipient_id, $r->created_at->addDays(self::EVEN_DAYS)));

        return $last;
    }
}

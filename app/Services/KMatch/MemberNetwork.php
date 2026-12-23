<?php

namespace App\Services\KMatch;

use App\Enums\OneToOneStatus;
use App\Enums\ReferralStatus;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\User;
use App\Services\Features;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chi conosce chi, dentro Kommunity (pagina "La tua rete", flag kmatch_network).
 *
 * Due persone si conoscono se hanno fatto un 1:1, si sono scambiate una referenza o dei messaggi,
 * qualcuno le ha presentate, una ha invitato l'altra, hanno risposto "Ci conosciamo già" a un K-Match
 * o hanno confermato entrambe di essersi conosciute a un evento (flag kmatch_event_network).
 *
 * I messaggi contano solo se hanno scritto entrambe, in una conversazione a due. Il tipo di legame
 * si mostra solo ai diretti interessati: agli altri si dice chi può presentare, mai perché.
 */
class MemberNetwork
{
    public const FLAG = 'kmatch_network';

    /** "Chi ti apre più porte": a parità di affinità conta quante persone nuove avvicina l'incontro. */
    public const DOORS_FLAG = 'kmatch_doors';

    /** "La tua rete è cresciuta": dopo un 1:1, chi può presentare la persona incontrata. */
    public const GROWTH_FLAG = 'kmatch_network_growth';

    /** @var array<int,array<int,string>>|null persona => [persona conosciuta => come] */
    private ?array $graph = null;

    /** @var array<int,true>|null persone che si possono mostrare */
    private ?array $visible = null;

    /** @var array<int,true>|null chi non vuole che gli chiedano presentazioni */
    private ?array $notBridges = null;

    /** Le funzioni che mostrano chi può presentare: con una di queste accesa vale la scelta di ognuno. */
    public static function bridgeChoiceOn(): bool
    {
        return Features::enabled(self::FLAG) || Features::enabled(NeedFinder::FLAG)
            || Features::enabled(self::DOORS_FLAG) || Features::enabled(self::GROWTH_FLAG);
    }

    /** I contatti in comune si cercano in tutta la rete, non solo tra i 1:1. */
    public static function findsMutual(): bool
    {
        return Features::enabled(self::FLAG) || Features::enabled(self::GROWTH_FLAG);
    }

    /** Questa persona accetta che le chiedano di presentare chi conosce? */
    public function isBridge(int $userId): bool
    {
        $this->notBridges ??= array_fill_keys(DB::table('member_profiles')->where('match_bridge', false)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all(), true);

        return ! isset($this->notBridges[$userId]);
    }

    /** Quante persone nuove si avvicinano a $viewerId se incontra $otherId. */
    public function opens(int $viewerId, int $otherId): int
    {
        return count($this->through($viewerId, $otherId));
    }

    /** @return array<int,int> persone che $otherId può presentare a $viewerId */
    public function through(int $viewerId, int $otherId): array
    {
        return $this->isBridge($otherId)
            ? array_keys(array_diff_key(array_intersect_key($this->known($otherId), $this->visible()), $this->known($viewerId), [$viewerId => true]))
            : [];
    }

    /** @return array<int,string> persona => one_to_one | referral | intro | message | event | invite | know */
    public function known(int $userId): array
    {
        return $this->graph()[$userId] ?? [];
    }

    public function connected(int $a, int $b): bool
    {
        return isset($this->graph()[$a][$b]);
    }

    /** @return array<int,int> persone che conoscono entrambi e accettano di presentare */
    public function mutual(int $a, int $b): array
    {
        return array_values(array_filter(
            array_keys(array_intersect_key($this->known($a), $this->known($b))),
            fn (int $id) => $id !== $a && $id !== $b && $this->isBridge($id),
        ));
    }

    /**
     * I tre cerchi intorno a una persona, solo con membri visibili in K-Members.
     *
     * @return array{first:array<int,string>, second:array<int,array<int,int>>, third:array<int,array{0:int,1:int}>}
     *         first: persona => come la conosci; second: persona => chi può presentartela;
     *         third: persona => [chi conosci, chi ti può presentare e la conosce]
     */
    public function circles(int $userId): array
    {
        $visible = $this->visible();
        $first = array_intersect_key($this->known($userId), $visible);

        $second = [];
        foreach (array_filter(array_keys($first), $this->isBridge(...)) as $friend) {
            foreach (array_keys(array_intersect_key($this->known($friend), $visible)) as $id) {
                if ($id !== $userId && ! $this->connected($userId, $id)) {
                    $second[$id][] = $friend;
                }
            }
        }
        // Prima chi si raggiunge tramite più persone
        uasort($second, fn (array $x, array $y) => count($y) <=> count($x));

        $third = [];
        foreach ($second as $middle => $friends) {
            if (! $this->isBridge($middle)) {
                continue;
            }
            foreach (array_keys(array_intersect_key($this->known($middle), $visible)) as $id) {
                if ($id !== $userId && ! isset($second[$id]) && ! isset($third[$id]) && ! $this->connected($userId, $id)) {
                    $third[$id] = [$friends[0], $middle];
                }
            }
        }

        return ['first' => $first, 'second' => $second, 'third' => $third];
    }

    /** @param array<int,int> $ids @return Collection<int,User> per id, con i dati della scheda */
    public function people(array $ids): Collection
    {
        return User::query()->whereIn('id', $ids)
            ->with(['memberProfile.professions', 'memberProfile.city.region', 'memberProfile.region', 'memberOnepage'])
            ->get()->keyBy('id');
    }

    /** @return array<int,true> */
    private function visible(): array
    {
        return $this->visible ??= array_fill_keys(DB::table('member_profiles')
            ->where('is_active', true)->where('is_visible_in_directory', true)->where('onboarding_completed', true)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all(), true);
    }

    /** @return array<int,array<int,string>> */
    private function graph(): array
    {
        if ($this->graph !== null) {
            return $this->graph;
        }
        $this->graph = [];

        // Dal legame più debole al più forte: l'ultimo scritto è quello mostrato
        $this->link(DB::table('users')->whereNotNull('invited_by_user_id')->get(['id as a', 'invited_by_user_id as b']), 'invite');
        $this->link(DB::table('member_matches')->where('status', MemberMatch::STATUS_DECLINED)->where('decline_reason', 'already_know')
            ->get(['user_id as a', 'matched_user_id as b']), 'know');
        if (Features::isOn(EventAcquaintances::FLAG)) {
            $this->link(DB::table('event_acquaintances as x')
                ->join('event_acquaintances as y', fn ($join) => $join->on('y.event_id', '=', 'x.event_id')
                    ->on('y.user_id', '=', 'x.other_id')->on('y.other_id', '=', 'x.user_id'))
                ->where('x.met', true)->where('y.met', true)->get(['x.user_id as a', 'x.other_id as b']), 'event');
        }
        if ((string) (Features::settings(self::FLAG)['conta_messaggi'] ?? '1') !== '0') {
            $this->link($this->conversations(), 'message');
        }
        foreach ([['requester_id', 'target_id'], ['requester_id', 'introducer_id'], ['target_id', 'introducer_id']] as [$a, $b]) {
            $this->link(DB::table('member_introductions')->where('status', MemberIntroduction::ACCEPTED)->get(["{$a} as a", "{$b} as b"]), 'intro');
        }
        $this->link(DB::table('referrals')->whereNotIn('status', [ReferralStatus::Cancelled->value, ReferralStatus::Rejected->value])
            ->get(['sender_id as a', 'recipient_id as b']), 'referral');
        $this->link(DB::table('one_to_one_requests')
            ->where(fn ($q) => $q->where('status', OneToOneStatus::Completed->value)
                ->orWhere(fn ($q) => $q->where('status', OneToOneStatus::Accepted->value)->where('requested_at', '<', now())))
            ->get(['requester_id as a', 'recipient_id as b']), 'one_to_one');

        return $this->graph;
    }

    /** Conversazioni a due in cui hanno scritto entrambi. */
    private function conversations(): Collection
    {
        $pairs = DB::table('conversation_participants')->select('conversation_id')
            ->groupBy('conversation_id')->havingRaw('COUNT(*) = 2');

        return DB::table('messages')->whereIn('conversation_id', $pairs)
            ->groupBy('conversation_id')->havingRaw('COUNT(DISTINCT user_id) = 2')
            ->get([DB::raw('MIN(user_id) as a'), DB::raw('MAX(user_id) as b')]);
    }

    private function link(Collection $rows, string $how): void
    {
        foreach ($rows as $row) {
            [$a, $b] = [(int) $row->a, (int) $row->b];
            if ($a && $b && $a !== $b) {
                $this->graph[$a][$b] = $this->graph[$b][$a] = $how;
            }
        }
    }
}

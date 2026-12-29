<?php

namespace App\Services;

use App\Models\FeatureFlag;
use App\Models\KMatchFavor;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Cosa funziona" (admin): dove si ferma chi si iscrive e quante persone usano ogni funzione.
 * Conta solo ciò che le tabelle registrano già: nessun tracciamento nuovo. Dove il sito non
 * registra l'uso (pagine da leggere, email automatiche) lo dice, invece di mostrare uno zero.
 */
class FeatureUsage
{
    public const DAYS = 30;

    /** Sotto questa quota di membri attivi una funzione è "poco usata". */
    public const LOW_SHARE = 10;

    /** Quante persone ferme elencare per ogni passo. */
    public const LISTED = 30;

    /** Flag → da dove si vede chi la usa. Ogni voce: tabella, colonna persona, colonna data, condizione. */
    private function measured(): array
    {
        return [
            'one_to_one_followup'    => [['one_to_one_requests', 'requester_id', 'requester_completed_at'], ['one_to_one_requests', 'recipient_id', 'recipient_completed_at']],
            'one_to_one_commitments' => [['one_to_one_commitments', 'author_id', 'created_at']],
            'ai_matching'            => [['member_matches', 'user_id', 'responded_at']],
            'kmatch_weekly_goal'     => [['member_profiles', 'user_id', 'match_goal_set_at']],
            'kmatch_present'         => [['member_introductions', 'introducer_id', 'created_at', ['origin', '=', 'offer']]],
            'kmatch_network'         => [['member_introductions', 'requester_id', 'created_at', ['origin', '=', 'request']]],
            'kmatch_help'            => [['kmatch_help_requests', 'user_id', 'created_at'], ['kmatch_help_replies', 'user_id', 'answered_at']],
            'kmatch_event_network'   => [['event_acquaintances', 'user_id', 'created_at']],
            'kmatch_favors'          => [['kmatch_favors', 'user_id', 'created_at', ['outcome', '!=', KMatchFavor::SKIPPED]]],
            'gift_meeting'           => [['gift_invites', 'user_id', 'created_at']],
            'opportunity_board'      => [['opportunity_posts', 'user_id', 'created_at']],
            'my_contacts'            => [['member_contacts', 'owner_id', 'created_at']],
            'event_checkin'          => [['event_registrations', 'user_id', 'checked_in_at']],
            'event_guests'           => [['event_guests', 'inviter_id', 'created_at']],
            'pwa_push'               => [['push_subscriptions', 'user_id', 'created_at']],
        ];
    }

    /** Funzioni sempre presenti, senza interruttore. */
    private function core(): array
    {
        return [
            'Messaggi privati'         => [['messages', 'user_id', 'created_at']],
            'Chat del Pianeta'         => [['planet_chat_messages', 'user_id', 'created_at']],
            'Incontri 1:1 chiesti'     => [['one_to_one_requests', 'requester_id', 'created_at']],
            'Voto dopo l\'incontro 1:1' => [['one_to_one_references', 'author_id', 'created_at']],
            'Referenze date'           => [['referrals', 'sender_id', 'created_at']],
            'Risposte agli eventi'     => [['event_registrations', 'user_id', 'created_at']],
        ];
    }

    /** Lavorano da sole: contano gli effetti, non chi le usa. */
    private const AUTOMATIC = [
        'monthly_recap'        => 'Email automatica una volta al mese.',
        'planet_star'          => 'Scelta automatica del sito.',
        'weekly_digest'        => 'Email automatica una volta a settimana.',
        'member_reactivation'  => 'Email automatica a chi non si vede da tempo.',
        'profile_reminders'    => 'Email automatiche a chi ha il profilo da completare: guarda il passo "Profilo completo" qui sopra.',
        'reminders_one_to_one' => 'Promemoria automatici prima degli incontri.',
        'kmatch_next_date'     => 'Email automatica dopo un K-Meet.',
        'monthly_meeting'      => 'L\'evento nasce da solo: le presenze sono nella pagina dell\'evento.',
        'kmatch_missing'       => 'Le ricerche senza risultato sono in "Chi manca".',
    ];

    /** Tutti gli interruttori, con quante persone usano ciascuna funzione. */
    public function features(): Collection
    {
        $active = $this->activeMembers();
        $measured = $this->measured();
        $flags = FeatureFlag::query()->orderBy('display_order')->orderBy('name')->get();

        return $flags->map(function (FeatureFlag $flag) use ($measured, $active): array {
            $use = isset($measured[$flag->key]) ? $this->count($measured[$flag->key]) : null;
            $isNew = (bool) $flag->created_at?->gt(now()->subDays(self::DAYS));

            return $this->row($flag->name, $flag->is_enabled, $use, $active, $isNew,
                self::AUTOMATIC[$flag->key] ?? 'Si guarda e basta: il sito non registra le visite.')
                + ['trial' => $flag->is_enabled && Features::audienceUserIds($flag->key) !== null];
        });
    }

    public function basics(): Collection
    {
        $active = $this->activeMembers();

        return collect($this->core())->map(fn (array $sources, string $name): array => $this->row($name, true, $this->count($sources), $active, false, '') + ['trial' => false])->values();
    }

    public function activeMembers(): int
    {
        return once(fn (): int => User::query()->where('last_seen_at', '>=', now()->subDays(self::DAYS))->count());
    }

    /** @param  array{now:int,before:int,last:?Carbon}|null  $use */
    private function row(string $name, bool $on, ?array $use, int $active, bool $isNew, string $note): array
    {
        $share = $use && $active > 0 ? min(100, (int) round(100 * $use['now'] / $active)) : 0;
        $verdict = match (true) {
            ! $on             => 'off',
            $use === null     => 'unknown',
            $share >= self::LOW_SHARE => 'used',
            $isNew            => 'early',
            $use['now'] > 0   => 'low',
            $use['last'] !== null => 'stopped',
            default           => 'never',
        };

        return ['name' => $name, 'verdict' => $verdict, 'share' => $share, 'note' => $use === null ? $note : '']
            + ($use ?? ['now' => null, 'before' => null, 'last' => null]);
    }

    /**
     * Persone diverse negli ultimi 30 giorni e nei 30 prima, e ultimo uso. Null se manca una tabella.
     *
     * @return array{now:int,before:int,last:?Carbon}|null
     */
    private function count(array $sources): ?array
    {
        $since = now()->subDays(self::DAYS);
        $people = collect();
        $last = null;
        foreach ($sources as $source) {
            [$table, $person, $date] = $source;
            if (! Schema::hasTable($table) || ! Schema::hasColumns($table, [$person, $date])) {
                return null;
            }
            $base = DB::table($table)->whereNotNull($person)->whereNotNull($date)
                ->when($source[3] ?? null, fn ($q, array $where) => $q->where(...$where));
            $last = max($last, (clone $base)->max($date));
            $people = $people->concat((clone $base)->where($date, '>=', now()->subDays(2 * self::DAYS))
                ->groupBy($person)->selectRaw("{$person} as person, max({$date}) as latest, min({$date}) as earliest")->get());
        }

        return [
            'now'    => $people->filter(fn ($p) => Carbon::parse($p->latest)->gte($since))->pluck('person')->unique()->count(),
            'before' => $people->filter(fn ($p) => Carbon::parse($p->earliest)->lt($since))->pluck('person')->unique()->count(),
            'last'   => $last ? Carbon::parse($last) : null,
        ];
    }

    /**
     * Il percorso di chi si iscrive. "count" = quante persone hanno fatto quel passo;
     * "stuck" = quelle per cui è il primo passo che manca.
     */
    public function journey(): Collection
    {
        $users = User::query()->with('memberProfile:id,user_id,onboarding_completed,match_enabled,is_active,is_visible_in_directory')
            ->get(['id', 'name', 'email_verified_at', 'last_seen_at', 'created_at']);
        $ids = fn (string $table, string $column, ?\Closure $where = null): array => DB::table($table)
            ->when($where, fn ($q) => $where($q))->whereNotNull($column)->distinct()->pluck($column)->flip()->all();
        $done = fn ($q) => $q->where('status', 'completed');
        $asked = fn ($q) => $q->whereNotIn('status', ['declined', 'cancelled', 'expired']);
        $matched = $ids('member_matches', 'user_id');
        $meetings = $ids('one_to_one_requests', 'requester_id', $asked) + $ids('one_to_one_requests', 'recipient_id', $asked);
        $met = $ids('one_to_one_requests', 'requester_id', $done) + $ids('one_to_one_requests', 'recipient_id', $done);
        $referred = $ids('referrals', 'sender_id');
        $recent = now()->subDays(self::DAYS);

        $steps = [
            ['Email confermata', 'Non hanno aperto il collegamento di conferma: spesso l\'email è finita nello spam.', fn ($u) => $u->email_verified_at !== null],
            ['Profilo completo', 'Mancano professione, città o telefono: senza non si trovano e non ricevono K-Meet.', fn ($u) => (bool) $u->memberProfile?->onboarding_completed],
            ['Visti negli ultimi 30 giorni', 'Profilo a posto ma non entrano più: un messaggio personale vale più di un\'email.', fn ($u) => (bool) $u->last_seen_at?->gte($recent)],
            ['In K-Meet', 'Hanno spento i K-Meet, oppure il profilo non è attivo o non è visibile.', fn ($u) => $u->memberProfile && $u->memberProfile->match_enabled && $u->memberProfile->is_active && $u->memberProfile->is_visible_in_directory],
            ['Hanno ricevuto un K-Meet', 'Nessun K-Meet finora: controlla i suggerimenti in attesa e le professioni che cercano.', fn ($u) => isset($matched[$u->id])],
            ['Hanno un 1:1 in corso o fatto', 'Hanno ricevuto un K-Meet ma non è diventato un incontro.', fn ($u) => isset($meetings[$u->id])],
            ['Hanno concluso un 1:1', 'L\'incontro è fissato, oppure c\'è stato ma nessuno l\'ha segnato come fatto.', fn ($u) => isset($met[$u->id])],
            ['Hanno dato una referenza', 'Si incontrano ma non hanno ancora segnalato un cliente a qualcuno.', fn ($u) => isset($referred[$u->id])],
        ];

        $total = $users->count();
        $left = $users;
        $rows = collect([['name' => 'Iscritti', 'hint' => '', 'count' => $total, 'share' => $total ? 100 : 0, 'stuck' => 0, 'people' => collect()]]);
        foreach ($steps as [$name, $hint, $passes]) {
            [$go, $stuck] = $left->partition($passes);
            $count = $users->filter($passes)->count();
            $rows->push([
                'name' => $name, 'hint' => $hint, 'count' => $count,
                'share' => $total ? (int) round(100 * $count / $total) : 0,
                'stuck' => $stuck->count(),
                'people' => $stuck->sortByDesc(fn ($u) => $u->last_seen_at?->timestamp ?? 0)->take(self::LISTED)->values(),
            ]);
            $left = $go;
        }

        return $rows;
    }
}

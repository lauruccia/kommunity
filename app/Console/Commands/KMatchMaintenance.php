<?php

namespace App\Console\Commands;

use App\Models\MemberMatchSuggestion;
use App\Notifications\ActivityNotification;
use App\Services\Activity;
use App\Services\KMatch\IntroductionOutcomes;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\MatchRhythm;
use Illuminate\Console\Command;

/**
 * Manutenzione giornaliera K-Match: promemoria a 7/14 giorni, scadenza a 21
 * con nuovo match, richiesta feedback dopo i One-to-One completati, seguito delle presentazioni,
 * data del prossimo match, inviti vecchi da cancellare.
 */
class KMatchMaintenance extends Command
{
    protected $signature = 'kommunity:kmatch-maintenance';

    protected $description = 'K-Match: promemoria, scadenze e richieste di feedback';

    public function handle(KMatchService $kmatch, IntroductionOutcomes $outcomes, MatchRhythm $rhythm): int
    {
        if (! KMatchService::enabled()) {
            $this->info('K-Match disattivato (feature flag ai_matching).');

            return self::SUCCESS;
        }

        $s = $kmatch->maintenance();
        $news = $outcomes->track();
        $dates = $rhythm->notifyNext();
        // I match in attesa non arrivano a nessuno finché un admin non li approva
        $waiting = MemberMatchSuggestion::query()->pending();
        if ((clone $waiting)->where('created_at', '>=', now()->subDay())->exists()) {
            Activity::tellAdmins(new ActivityNotification('matches_waiting', ['n' => $waiting->count()], url('/admin/member-match-suggestions'), null, '🤝'));
        }
        $this->info("Promemoria: {$s['reminded']}, scaduti: {$s['expired']}, sostituiti: {$s['replaced']}, completati: {$s['completed']}, seguito delle presentazioni: {$news}, prossimo match: {$dates}.");

        return self::SUCCESS;
    }
}

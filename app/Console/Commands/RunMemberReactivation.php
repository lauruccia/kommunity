<?php

namespace App\Console\Commands;

use App\Services\MemberReactivation;
use Illuminate\Console\Command;

/** Riattivazione dei membri silenziosi: messaggio al membro a 30 giorni, avviso al leader a 60. */
class RunMemberReactivation extends Command
{
    protected $signature = 'kommunity:member-reactivation {--user= : Solo per questo utente (id)}';

    protected $description = 'Scrive ai membri fermi da 30 giorni e avvisa i leader per quelli fermi da 60';

    public function handle(MemberReactivation $reactivation): int
    {
        if (! MemberReactivation::enabled()) {
            $this->info('Riattivazione spenta (feature flag member_reactivation).');

            return self::SUCCESS;
        }

        $stats = $reactivation->run($this->option('user') ? (int) $this->option('user') : null);
        $this->info("Riattivazione: {$stats['members']} messaggi ai membri, {$stats['leaders']} avvisi ai leader.");

        return self::SUCCESS;
    }
}

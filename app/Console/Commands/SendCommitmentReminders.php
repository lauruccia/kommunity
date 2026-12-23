<?php

namespace App\Console\Commands;

use App\Enums\OneToOneStatus;
use App\Models\OneToOneCommitment;
use App\Notifications\OneToOneCommitmentNotification;
use App\Services\Features;
use App\Services\OneToOne\OneToOneCommitments;
use Illuminate\Console\Command;

/**
 * Primi passi dopo il 1:1 (feature flag one_to_one_commitments):
 * il giorno scelto lo ricorda a chi l'ha scritto; una settimana dopo chiede
 * all'altra persona com'è andata. Un messaggio solo per ciascuno dei due momenti.
 */
class SendCommitmentReminders extends Command
{
    protected $signature = 'kommunity:commitment-reminders';

    protected $description = 'Promemoria e verifica dei primi passi scritti dopo i 1:1.';

    /** Oltre questi giorni di ritardo (cron fermo, funzione riaccesa) non si scrive più. */
    private const MAX_DELAY_DAYS = 14;

    public function handle(OneToOneCommitments $commitments): int
    {
        if (! Features::isOn(OneToOneCommitments::FLAG)) {
            $this->info('Feature flag "one_to_one_commitments" disattivata. Skip.');

            return self::SUCCESS;
        }

        $ask = OneToOneCommitment::ASK_AFTER_DAYS;
        $sent = [
            // Se è già ora di chiedere all'altro, il promemoria non serve più
            'due' => $this->send($commitments, OneToOneCommitmentNotification::DUE, 'reminded_at', 0, $ask - 1),
            'ask' => $this->send($commitments, OneToOneCommitmentNotification::ASK, 'asked_at', $ask, $ask + self::MAX_DELAY_DAYS),
        ];
        $this->info("Primi passi: {$sent['due']} promemoria, {$sent['ask']} verifiche.");

        return self::SUCCESS;
    }

    private function send(OneToOneCommitments $commitments, string $stage, string $column, int $fromDays, int $toDays): int
    {
        $count = 0;
        OneToOneCommitment::query()
            ->with(['author', 'recipient'])
            ->whereNull('outcome')->whereNull($column)
            ->whereDate('due_on', '<=', now()->subDays($fromDays)->toDateString())
            ->whereDate('due_on', '>=', now()->subDays($toDays)->toDateString())
            ->whereHas('oneToOneRequest', fn ($q) => $q->whereIn('status', [OneToOneStatus::Accepted->value, OneToOneStatus::Completed->value]))
            ->get()
            ->each(function (OneToOneCommitment $c) use ($commitments, $stage, $column, &$count): void {
                $to = $stage === OneToOneCommitmentNotification::ASK ? $c->recipient : $c->author;
                if (Features::allows(OneToOneCommitments::FLAG, $to) && $commitments->notify($c, $stage)) {
                    $c->update([$column => now()]);
                    $count++;
                }
            });

        return $count;
    }
}

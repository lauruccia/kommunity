<?php

namespace App\Console\Commands;

use App\Enums\OneToOneStatus;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\OneToOneFollowupNotification;
use App\Services\Features;
use App\Services\OneToOne\OneToOneJourney;
use Illuminate\Console\Command;

/**
 * Promemoria dopo il 1:1 (feature flag one_to_one_followup):
 * - 2 ore dopo l'orario: "Vi siete visti? Conferma e lascia il feedback"
 * - 3 giorni dopo: secondo e ultimo promemoria
 * Solo a chi non ha ancora lasciato il feedback (il feedback conferma anche l'incontro).
 *
 * Una sola colonna (followup_sent_at): vuota = nessun promemoria;
 * prima dei 3 giorni dall'incontro = mandato il primo; dopo = mandati entrambi.
 */
class SendOneToOneFollowups extends Command
{
    protected $signature = 'kommunity:one-to-one-followup {--dry-run : Mostra cosa sarebbe inviato senza notificare}';

    protected $description = 'Promemoria dopo il 1:1: conferma l\'incontro e lascia il feedback.';

    public const FIRST_AFTER_HOURS = 2;
    public const LAST_AFTER_DAYS = 3;
    /** Il primo promemoria parte solo per incontri recenti (niente email per 1:1 vecchi). */
    public const FIRST_MAX_AGE_DAYS = 2;

    public function handle(OneToOneJourney $journey): int
    {
        if (! Features::enabled('one_to_one_followup', true)) {
            $this->info('Feature flag "one_to_one_followup" disattivata. Skip.');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $sent = ['first' => 0, 'last' => 0];
        $statuses = [OneToOneStatus::Accepted->value, OneToOneStatus::Completed->value];

        // 1. Primo promemoria
        OneToOneRequest::query()
            ->with(['requester', 'recipient', 'references'])
            ->whereIn('status', $statuses)
            ->whereNull('followup_sent_at')
            ->whereBetween('requested_at', [now()->subDays(self::FIRST_MAX_AGE_DAYS), now()->subHours(self::FIRST_AFTER_HOURS)])
            ->get()
            ->each(function (OneToOneRequest $r) use ($journey, $dry, &$sent): void {
                $sent['first'] += $this->notifyParticipants($r, 'first', $journey, $dry);
            });

        // 2. Ultimo promemoria (dopo 3 giorni, se il primo è partito prima dei 3 giorni)
        OneToOneRequest::query()
            ->with(['requester', 'recipient', 'references'])
            ->whereIn('status', $statuses)
            ->whereNotNull('followup_sent_at')
            ->whereBetween('requested_at', [now()->subDays(self::LAST_AFTER_DAYS + 7), now()->subDays(self::LAST_AFTER_DAYS)])
            ->get()
            ->filter(fn (OneToOneRequest $r) => $r->followup_sent_at->lt($r->requested_at->copy()->addDays(self::LAST_AFTER_DAYS)))
            ->each(function (OneToOneRequest $r) use ($journey, $dry, &$sent): void {
                $sent['last'] += $this->notifyParticipants($r, 'last', $journey, $dry);
            });

        $this->info("Promemoria dopo il 1:1 — primi: {$sent['first']} | ultimi: {$sent['last']}" . ($dry ? ' (dry-run)' : ''));

        return self::SUCCESS;
    }

    private function notifyParticipants(OneToOneRequest $r, string $stage, OneToOneJourney $journey, bool $dry): int
    {
        $count = 0;
        foreach ([$r->requester, $r->recipient] as $user) {
            if (! $user instanceof User || ! $journey->needsFollowup($r, (int) $user->id)) {
                continue;
            }
            if (! $dry) {
                try {
                    $user->notify(new OneToOneFollowupNotification($r, $stage));
                } catch (\Throwable $e) {
                    $this->error("  ✗ #{$r->id} → {$user->id}: {$e->getMessage()}");
                    continue;
                }
            }
            $this->line("  ✓ [{$stage}] #{$r->id} → {$user->name}");
            $count++;
        }
        if (! $dry) {
            $r->forceFill(['followup_sent_at' => now()])->saveQuietly();
        }

        return $count;
    }
}

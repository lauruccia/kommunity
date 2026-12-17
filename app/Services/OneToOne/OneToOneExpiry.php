<?php

namespace App\Services\OneToOne;

use App\Enums\OneToOneStatus;
use App\Models\OneToOneRequest;
use App\Notifications\OneToOneExpiredNotification;
use Illuminate\Support\Carbon;

/**
 * Richieste One-to-One senza risposta → stato "Scaduta":
 *  - con data proposta: quando la data è passata;
 *  - senza data: dopo 14 giorni senza risposta.
 * Chi aveva proposto riceve un avviso gentile solo se la scadenza è recente
 * (ultimi 7 giorni): le richieste vecchie di mesi si chiudono in silenzio.
 *
 * Usato dal comando orario e, per l'utente collegato, all'apertura di
 * dashboard e Agenda relazionale (così funziona anche senza cron).
 */
class OneToOneExpiry
{
    public const NO_DATE_DAYS = 14;

    public const NOTIFY_WITHIN_DAYS = 7;

    /** @return array{expired:int, notified:int} */
    public function run(?int $onlyUserId = null): array
    {
        $now = now();
        $expired = 0;
        $notified = 0;

        OneToOneRequest::query()
            ->with(['requester', 'recipient'])
            ->whereIn('status', [OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value])
            ->when($onlyUserId, fn ($q) => $q->where(fn ($q) => $q->where('requester_id', $onlyUserId)->orWhere('recipient_id', $onlyUserId)))
            ->where(function ($q) use ($now) {
                $q->where(fn ($q) => $q->whereNotNull('requested_at')->where('requested_at', '<', $now))
                  ->orWhere(fn ($q) => $q->whereNull('requested_at')->where('updated_at', '<', $now->copy()->subDays(self::NO_DATE_DAYS)));
            })
            ->chunkById(200, function ($requests) use (&$expired, &$notified, $now) {
                foreach ($requests as $request) {
                    /** @var OneToOneRequest $request */
                    $expiredAt = $request->requested_at
                        ?? Carbon::parse($request->updated_at)->addDays(self::NO_DATE_DAYS);

                    // Chi aspettava la risposta: chi ha proposto la riprogrammazione, altrimenti il richiedente
                    $proposerId = $request->status === OneToOneStatus::Rescheduled && $request->rescheduled_by
                        ? (int) $request->rescheduled_by
                        : (int) $request->requester_id;

                    $request->forceFill(['status' => OneToOneStatus::Expired])->saveQuietly();
                    $expired++;

                    if ($expiredAt->greaterThan($now->copy()->subDays(self::NOTIFY_WITHIN_DAYS))) {
                        $proposer = $proposerId === (int) $request->requester_id ? $request->requester : $request->recipient;
                        $other    = $proposerId === (int) $request->requester_id ? $request->recipient : $request->requester;
                        if ($proposer && $other) {
                            try {
                                $proposer->notify(new OneToOneExpiredNotification($request, $other->name));
                                $notified++;
                            } catch (\Throwable $e) {
                                report($e);
                            }
                        }
                    }
                }
            });

        return ['expired' => $expired, 'notified' => $notified];
    }
}

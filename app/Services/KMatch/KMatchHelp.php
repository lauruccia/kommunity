<?php

namespace App\Services\KMatch;

use App\Models\KMatchHelpReply;
use App\Models\KMatchHelpRequest;
use App\Models\User;
use App\Notifications\KMatchHelpNotification;
use App\Services\Features;
use Illuminate\Support\Facades\DB;

/**
 * "Puoi aiutare qualcuno?" (flag kmatch_help): la richiesta di "Di cosa hai bisogno?" arriva,
 * con il consenso di chi cerca, a poche persone adatte. Chi cerca vede solo chi si offre.
 */
class KMatchHelp
{
    public const FLAG = 'kmatch_help';

    /** Dopo due settimane la richiesta si chiude da sola. */
    public const OPEN_DAYS = 14;

    public const RECIPIENTS = 5;

    private const MAX_OPEN = 3;

    /** Chi ha già tante richieste a cui rispondere non ne riceve altre. */
    private const MAX_WAITING = 5;

    public function __construct(
        private readonly KMatchService $kmatch,
        private readonly NeedFinder $finder,
    ) {}

    public static function enabled(): bool
    {
        return NeedFinder::enabled() && Features::enabled(self::FLAG);
    }

    /** @return array<int,int> persone a cui mandare la richiesta, dalla più adatta */
    public function recipients(int $viewerId, string $need, string $mode, string $zone): array
    {
        $ids = $this->finder->suitable($viewerId, $need, $mode, $zone);
        foreach ([NeedFinder::FLAG, self::FLAG] as $flag) {
            if (($audience = Features::audienceUserIds($flag)) !== null) {
                $ids = array_intersect($ids, $audience);
            }
        }
        $busy = KMatchHelpReply::query()->whereIn('user_id', $ids)->whereNull('offered')
            ->whereHas('request', fn ($q) => $q->open())
            ->groupBy('user_id')->havingRaw('COUNT(*) >= ?', [self::MAX_WAITING])->pluck('user_id')->all();

        return array_slice(array_values(array_diff($ids, $busy)), 0, self::RECIPIENTS);
    }

    public function openRequest(int $userId, string $need): ?KMatchHelpRequest
    {
        return KMatchHelpRequest::query()->open()->where('user_id', $userId)->where('need', $need)->first();
    }

    public function canAsk(int $userId): bool
    {
        return KMatchHelpRequest::query()->open()->where('user_id', $userId)->count() < self::MAX_OPEN;
    }

    /** @param array<int,int> $recipients */
    public function ask(User $viewer, string $need, string $mode, array $recipients): KMatchHelpRequest
    {
        $request = DB::transaction(function () use ($viewer, $need, $mode, $recipients): KMatchHelpRequest {
            $request = KMatchHelpRequest::query()->create(['user_id' => $viewer->id, 'need' => $need, 'mode' => $mode]);
            $request->replies()->createMany(array_map(fn (int $id) => ['user_id' => $id], $recipients));

            return $request;
        });
        foreach ($recipients as $id) {
            $this->kmatch->notifyUser($id, new KMatchHelpNotification($request, KMatchHelpNotification::ASKED));
        }

        return $request;
    }

    public function answer(KMatchHelpReply $reply, bool $offered, ?string $note): void
    {
        $reply->update(['offered' => $offered, 'note' => $offered ? $note : null, 'answered_at' => now()]);
        if ($offered) {
            $this->kmatch->notifyUser($reply->request->user_id, new KMatchHelpNotification($reply->request, KMatchHelpNotification::OFFERED, $reply));
        }
    }
}

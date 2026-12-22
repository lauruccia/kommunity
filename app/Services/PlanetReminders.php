<?php

namespace App\Services;

use App\Models\Chapter;
use App\Models\ChapterJoinRequest;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Notifications\PlanetNoticeNotification;
use App\Support\PlanetAccess;
use Illuminate\Support\Collection;

/** Avvisi a chi decide: si è liberato un posto, oppure una richiesta aspetta da troppo. */
class PlanetReminders
{
    public const LEADER_DAYS = 3;
    public const ADMIN_DAYS = 7;

    public function __construct(private readonly PlanetMembership $membership) {}

    /** Avvisa una volta per ogni persona che arriva in cima alla lista con un posto libero. */
    public function freeSeats(?Chapter $only = null): int
    {
        $sent = 0;
        $chapters = $only ? [$only] : Chapter::query()
            ->whereIn('id', ChapterJoinRequest::query()->whereIn('status', PlanetMembership::OPEN)->select('chapter_id'))->get();

        foreach ($chapters as $chapter) {
            $waiting = $this->membership->waitingList($chapter);

            if ($chapter->isFull()) {
                // Il prossimo posto che si libera va segnalato di nuovo
                (clone $waiting)->toBase()->update(['waitlist_notified_at' => null]);

                continue;
            }

            $first = $waiting->with('user')->first();
            if (! $first?->user || $first->waitlist_notified_at) {
                continue;
            }

            $this->notify(PlanetAccess::usersWith($chapter->id, PlanetAccess::APPROVE, withAdmins: true), 'free_seat', $chapter, ['name' => $first->user->name]);
            $this->mark(ChapterJoinRequest::query()->whereKey($first->id), 'waitlist_notified_at');
            $sent++;
        }

        return $sent;
    }

    /** Dopo 3 giorni un promemoria al leader, dopo 7 agli admin. Un solo avviso per Pianeta. */
    public function forgotten(): int
    {
        $sent = 0;
        $limit = now()->subDays(self::LEADER_DAYS);
        $requests = fn () => ChapterJoinRequest::query()->whereIn('status', PlanetMembership::OPEN);
        $applications = fn () => MembershipApplication::query()->pending();

        // [colonna, da quando, a chi]
        $late = [
            'reminded_at' => [
                $requests()->whereNull('reminded_at')->where('updated_at', '<=', $limit),
                $applications()->whereNull('reminded_at')->whereNotNull('chapter_id')->where('created_at', '<=', $limit),
            ],
            'escalated_at' => [
                $requests()->whereNull('escalated_at')->where('reminded_at', '<=', now()->subDays(self::ADMIN_DAYS - self::LEADER_DAYS)),
                $applications()->whereNull('escalated_at')->whereNotNull('chapter_id')
                    ->where('reminded_at', '<=', now()->subDays(self::ADMIN_DAYS - self::LEADER_DAYS)),
            ],
        ];

        foreach ($late as $column => [$lateRequests, $lateApplications]) {
            $ids = (clone $lateRequests)->pluck('chapter_id')->merge((clone $lateApplications)->pluck('chapter_id'))->unique();

            foreach (Chapter::query()->whereIn('id', $ids)->get() as $chapter) {
                $leaders = PlanetAccess::usersWith($chapter->id, PlanetAccess::APPROVE);
                $toAdmins = $column === 'escalated_at' || $leaders->isEmpty();
                $count = $requests()->where('chapter_id', $chapter->id)->count() + $applications()->where('chapter_id', $chapter->id)->count();

                $this->notify($toAdmins ? PlanetAccess::admins() : $leaders, 'reminder', $chapter, ['n' => $count]);
                foreach ([$lateRequests, $lateApplications] as $query) {
                    $rows = (clone $query)->where('chapter_id', $chapter->id)->pluck('id');
                    $model = $query->getModel()->newQuery()->whereKey($rows);
                    // Senza leader sono già stati avvisati gli admin: niente secondo avviso
                    $this->mark($model, ...($toAdmins ? ['reminded_at', 'escalated_at'] : ['reminded_at']));
                }
                $sent++;
            }
        }

        return $sent;
    }

    /** Aggiorna senza toccare updated_at, che indica da quanto si aspetta. */
    private function mark($query, string ...$columns): void
    {
        $query->toBase()->update(array_fill_keys($columns, now()));
    }

    private function notify(Collection $users, string $kind, Chapter $chapter, array $params): void
    {
        $users->each(fn (User $u) => $this->membership->notify($u, new PlanetNoticeNotification(
            $kind, $params + ['planet' => $chapter->name], route('planet-admin.show', [$chapter->id, 'richieste'])
        )));
    }
}

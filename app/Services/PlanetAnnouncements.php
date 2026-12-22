<?php

namespace App\Services;

use App\Models\PlanetAnnouncement;
use App\Models\User;
use App\Notifications\PlanetAnnouncementNotification;
use App\Support\PlanetAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Invio (subito o programmato) e letture delle comunicazioni del Pianeta. */
class PlanetAnnouncements
{
    /** @return int|null destinatari, oppure null se era già stata inviata */
    public function send(PlanetAnnouncement $announcement): ?int
    {
        // Chi la segna come inviata per primo la spedisce: mai due volte
        $claimed = PlanetAnnouncement::query()->whereKey($announcement->id)->whereNull('sent_at')->update(['sent_at' => now()]);
        if (! $claimed) {
            return null;
        }

        $recipients = $this->recipients($announcement);
        $announcement->refresh()->update(['recipients_count' => $recipients->count()]);
        Notification::send($recipients, new PlanetAnnouncementNotification($announcement));

        return $recipients->count();
    }

    public function sendDue(): int
    {
        $sent = 0;
        $due = PlanetAnnouncement::query()->whereNull('sent_at')->where('send_at', '<=', now())->with(['chapter', 'author'])->get();

        foreach ($due as $announcement) {
            // Nel frattempo l'autore può aver perso il permesso: resta in elenco, non parte
            if (! PlanetAccess::can($announcement->author, $announcement->chapter_id, PlanetAccess::ANNOUNCE)) {
                continue;
            }
            try {
                $sent += $this->send($announcement) === null ? 0 : 1;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }

    /** Segna come lette le comunicazioni mostrate, se la persona era tra i destinatari. */
    public function markRead(iterable $announcements, User $user): void
    {
        foreach ($announcements as $a) {
            $joined = DB::table('chapter_members')->where('chapter_id', $a->chapter_id)
                ->where('user_id', $user->id)->where('status', 'active')->value('joined_at');

            if ($a->user_id !== $user->id && $joined && $a->sent_at && $a->sent_at->gte($joined)) {
                DB::table('planet_announcement_reads')->insertOrIgnore([
                    'planet_announcement_id' => $a->id, 'user_id' => $user->id, 'read_at' => now(),
                ]);
            }
        }
    }

    /** @return Collection<int, User> */
    private function recipients(PlanetAnnouncement $announcement): Collection
    {
        $ids = $announcement->profession_ids;

        return $announcement->chapter->activeMembers()
            ->where('users.id', '!=', (int) $announcement->user_id)
            ->when($ids, fn ($query) => $query->whereHas('memberProfile', fn (Builder $p) => $p->where(
                fn (Builder $q) => $q->whereIn('profession_id', $ids)
                    ->orWhereHas('professions', fn (Builder $r) => $r->whereIn('professions.id', $ids))
            )))
            ->get();
    }
}

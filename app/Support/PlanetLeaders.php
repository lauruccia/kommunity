<?php

namespace App\Support;

use App\Models\Chapter;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pianeti guidati da un utente: chapters.leader_id, tabella chapter_leaders
 * oppure ruolo "Leader" nel Pianeta (chapter_member_roles → planet_roles).
 */
class PlanetLeaders
{
    /** @return array<int> */
    public static function chapterIds(User $user): array
    {
        $ids = Chapter::query()->where('leader_id', $user->id)->pluck('id')->all();

        $ids = array_merge($ids, DB::table('chapter_leaders')->where('user_id', $user->id)->pluck('chapter_id')->all());

        // Ruolo "Leader" assegnato nel Pianeta (Admin › Pianeti › Membri › Ruolo nel Pianeta)
        $ids = array_merge($ids, DB::table('chapter_member_roles as cmr')
            ->join('planet_roles as pr', 'pr.id', '=', 'cmr.role_id')
            ->where('cmr.user_id', $user->id)
            ->where(fn ($q) => $q->where('pr.slug', 'like', '%leader%')->orWhere('pr.name', 'like', '%leader%'))
            ->pluck('cmr.chapter_id')->all());

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** Chi è leader del Pianeta grazie al ruolo. @return array<int> */
    public static function byRole(int $chapterId): array
    {
        return DB::table('chapter_member_roles as cmr')
            ->join('planet_roles as pr', 'pr.id', '=', 'cmr.role_id')
            ->where('cmr.chapter_id', $chapterId)
            ->where(fn ($q) => $q->where('pr.slug', 'like', '%leader%')->orWhere('pr.name', 'like', '%leader%'))
            ->pluck('cmr.user_id')->all();
    }

    /** Tutti i leader del Pianeta. @return Collection<int, User> */
    public static function usersOf(Chapter $chapter): Collection
    {
        $ids = DB::table('chapter_leaders')->where('chapter_id', $chapter->id)->pluck('user_id')
            ->merge(self::byRole($chapter->id))
            ->push($chapter->leader_id)
            ->filter()->unique();

        return User::query()->whereIn('id', $ids)->get();
    }

    public static function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-community']);
    }
}

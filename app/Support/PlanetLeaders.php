<?php

namespace App\Support;

use App\Models\Chapter;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pianeti guidati da un utente: chapters.leader_id oppure tabella chapter_leaders.
 */
class PlanetLeaders
{
    /** @return array<int> */
    public static function chapterIds(User $user): array
    {
        $ids = Chapter::query()->where('leader_id', $user->id)->pluck('id')->all();

        if (Schema::hasTable('chapter_leaders')) {
            $ids = array_merge($ids, DB::table('chapter_leaders')->where('user_id', $user->id)->pluck('chapter_id')->all());
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    public static function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-community']);
    }
}

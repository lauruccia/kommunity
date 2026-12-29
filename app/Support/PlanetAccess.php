<?php

namespace App\Support;

use App\Models\Chapter;
use App\Models\PlanetRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Chi può fare cosa in un Pianeta.
 *
 * - Admin: tutto, in ogni Pianeta.
 * - Leader (chapters.leader_id o chapter_leaders): tutto, salvo che l'admin abbia
 *   scelto i permessi in Pianeti › Leader (chapter_leaders.permissions, NULL = tutti).
 * - Chi ha un ruolo nel Pianeta: i permessi di quel ruolo (planet_roles.permissions).
 */
class PlanetAccess
{
    public const APPROVE = 'members.approve';
    public const MEMBERS = 'members.manage';
    public const EVENTS = 'events.manage';
    public const ANNOUNCE = 'announcements';
    public const LIMITS = 'limits.manage';
    public const EDIT = 'planet.edit';
    public const ROLES = 'roles.assign';
    public const DISCOUNTS = 'discounts.manage';

    public const ALL = [
        self::APPROVE, self::MEMBERS, self::EVENTS, self::ANNOUNCE, self::LIMITS, self::EDIT, self::ROLES, self::DISCOUNTS,
    ];

    public static function can(?User $user, int $chapterId, string $permission): bool
    {
        if (! $user) {
            return false;
        }

        return PlanetLeaders::isAdmin($user)
            || in_array($permission, self::map($user)[$chapterId] ?? [], true);
    }

    /**
     * Pianeti in cui l'utente ha il permesso indicato (o almeno un permesso di gestione).
     *
     * @return array<int>
     */
    public static function chapterIds(User $user, ?string $permission = null): array
    {
        if (PlanetLeaders::isAdmin($user)) {
            return Chapter::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return array_keys(array_filter(
            self::map($user),
            fn (array $granted) => $permission ? in_array($permission, $granted, true) : (bool) array_intersect($granted, self::ALL)
        ));
    }

    /**
     * Leader e collaboratori del Pianeta con quel permesso, più gli admin se richiesto.
     *
     * @return Collection<int, User>
     */
    public static function usersWith(int $chapterId, string $permission, bool $withAdmins = false): Collection
    {
        $ids = DB::table('chapter_leaders')->where('chapter_id', $chapterId)->pluck('user_id')
            ->merge(DB::table('chapter_member_roles')->where('chapter_id', $chapterId)->pluck('user_id'))
            ->push(Chapter::query()->whereKey($chapterId)->value('leader_id'))
            ->filter()->unique();

        $users = User::query()->whereIn('id', $ids)->get()
            ->filter(fn (User $u) => in_array($permission, self::map($u)[$chapterId] ?? [], true));

        if ($withAdmins) {
            $users = $users->merge(self::admins());
        }

        return $users->unique('id')->values();
    }

    /** @return Collection<int, User> */
    public static function admins(): Collection
    {
        return User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['super-admin', 'admin-community']))->get();
    }

    /**
     * Ruoli che l'utente può assegnare: mai "Leader" (lo dà l'admin) e mai con
     * permessi di gestione che lui stesso non ha.
     *
     * @return Collection<int, PlanetRole>
     */
    public static function assignableRoles(User $user, int $chapterId): Collection
    {
        if (! self::can($user, $chapterId, self::ROLES)) {
            return collect();
        }

        $mine = PlanetLeaders::isAdmin($user) ? self::ALL : self::map($user)[$chapterId];

        return PlanetRole::query()->orderBy('sort_order')->orderBy('name')->get()
            ->reject(fn (PlanetRole $role) => Str::contains($role->slug . ' ' . $role->name, 'leader', ignoreCase: true)
                || array_diff(array_intersect($role->permissions ?? [], self::ALL), $mine) !== [])
            ->values();
    }

    /**
     * I permessi si leggono una volta sola per pagina: qui passano menu, sezioni e azioni.
     *
     * @return array<int, array<string>> chapter_id → permessi
     */
    private static function map(User $user): array
    {
        $request = request();
        // Fuori da una pagina (coda, comandi) si rilegge sempre
        if (! $request->route()) {
            return self::load($user);
        }

        $key = 'planet_access.' . $user->id;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, self::load($user));
        }

        return $request->attributes->get($key);
    }

    /** Dopo aver cambiato i permessi di qualcuno nella stessa richiesta. */
    public static function forget(int $userId): void
    {
        request()->attributes->remove('planet_access.' . $userId);
    }

    /** @return array<int, array<string>> */
    private static function load(User $user): array
    {
        $map = [];

        $rows = DB::table('chapter_leaders')->where('user_id', $user->id)->get();
        foreach ($rows as $row) {
            $permissions = $row->permissions ?? null;
            $map[(int) $row->chapter_id] = $permissions === null ? self::ALL : (array) json_decode($permissions, true);
        }

        foreach (Chapter::query()->where('leader_id', $user->id)->pluck('id') as $id) {
            $map[(int) $id] ??= self::ALL;
        }

        $roles = DB::table('chapter_member_roles as cmr')
            ->join('planet_roles as pr', 'pr.id', '=', 'cmr.role_id')
            ->where('cmr.user_id', $user->id)
            ->get(['cmr.chapter_id', 'pr.permissions']);
        foreach ($roles as $role) {
            $id = (int) $role->chapter_id;
            $map[$id] = array_values(array_unique([...($map[$id] ?? []), ...(array) json_decode($role->permissions ?? '[]', true)]));
        }

        return $map;
    }
}

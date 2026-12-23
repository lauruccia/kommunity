<?php

namespace App\Services\KMatch;

use App\Models\CompanyInterestType;
use App\Models\Profession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Voci per la scelta rapida di professioni e clienti tipo: prima quelle più indicate dagli altri membri. */
class PickerOptions
{
    /** @return Collection<int,array{id:int, name:string, sought:int}> */
    public static function professions(int $exceptProfileId): Collection
    {
        // Chi ha selezionato quasi tutte le professioni non ne cerca una in particolare
        $threshold = Profession::openToAllThreshold(Profession::query()->active()->count()) ?? PHP_INT_MAX;
        $openToAll = DB::table('member_profile_profession_interest')->groupBy('member_profile_id')
            ->havingRaw('COUNT(*) >= ?', [$threshold])->pluck('member_profile_id');

        return self::sort(
            Profession::query()->active()->get(['id', 'name']),
            DB::table('member_profile_profession_interest')
                ->whereNotIn('member_profile_id', $openToAll)->where('member_profile_id', '!=', $exceptProfileId)
                ->groupBy('profession_id')->selectRaw('profession_id, COUNT(*) as n')->pluck('n', 'profession_id'),
        );
    }

    /** @return Collection<int,array{id:int, name:string, sought:int}> */
    public static function clients(int $exceptProfileId): Collection
    {
        return self::sort(
            CompanyInterestType::query()->where('is_active', true)->get(['id', 'name']),
            DB::table('company_interest_type_member_profile')->where('member_profile_id', '!=', $exceptProfileId)
                ->groupBy('company_interest_type_id')->selectRaw('company_interest_type_id, COUNT(*) as n')->pluck('n', 'company_interest_type_id'),
        );
    }

    private static function sort(Collection $rows, Collection $sought): Collection
    {
        return $rows->toBase()
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'sought' => (int) ($sought[$row->id] ?? 0)])
            ->sortBy([['sought', 'desc'], ['name', 'asc']])->values();
    }
}

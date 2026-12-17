<?php

namespace App\Notifications;

use App\Models\MemberMatch;

/** Traduce le motivazioni salvate (chiave + parametri) in frasi. */
class KMatchText
{
    /** @return array<int,string> */
    public static function reasons(MemberMatch $match, ?string $otherName = null): array
    {
        return collect($match->reasons ?? [])
            ->map(fn ($r) => __('kmatch.reason_' . ($r['key'] ?? ''), array_merge(['name' => $otherName ?? ''], (array) ($r['params'] ?? []))))
            ->filter(fn ($t) => ! str_starts_with($t, 'kmatch.'))
            ->values()
            ->all();
    }
}

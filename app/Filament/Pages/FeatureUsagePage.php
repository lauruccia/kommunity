<?php

namespace App\Filament\Pages;

use App\Services\FeatureUsage;
use App\Services\KMatch\GiftGuests;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Schema;

/** Cosa funziona: percorso degli iscritti e uso delle funzioni. Solo lettura, solo admin. */
class FeatureUsagePage extends Page
{
    protected static ?string $slug = 'cosa-funziona';
    protected static ?string $navigationLabel = 'Cosa funziona';
    protected static ?string $title = 'Cosa funziona';
    protected static string|\UnitEnum|null $navigationGroup = 'Kommunity';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;
    protected static ?int $navigationSort = 90;
    protected string $view = 'filament.pages.feature-usage';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super-admin', 'admin-community']);
    }

    protected function getViewData(): array
    {
        $usage = app(FeatureUsage::class);
        $order = array_flip(['never', 'stopped', 'low', 'early', 'used', 'unknown', 'off']);

        return [
            'journey'  => $usage->journey(),
            'features' => $usage->features()->sortBy(fn (array $f): array => [$order[$f['verdict']], -$f['share']])->values(),
            'basics'   => $usage->basics()->sortByDesc('now')->values(),
            'active'   => $usage->activeMembers(),
            'gifts'    => Schema::hasTable('gift_email_blocks') ? GiftGuests::numbers() : [],
        ];
    }
}

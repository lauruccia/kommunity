<?php

namespace App\Filament\Resources\MissingNeeds\Pages;

use App\Filament\Resources\MissingNeeds\MissingNeedResource;
use Filament\Resources\Pages\ListRecords;

class ListMissingNeeds extends ListRecords
{
    protected static string $resource = MissingNeedResource::class;
}

<?php

namespace App\Filament\Resources\MissingNeeds;

use App\Filament\Concerns\RestrictedToAdmins;
use App\Filament\Resources\MissingNeeds\Pages\ListMissingNeeds;
use App\Models\KMatchMissingNeed;
use App\Services\Features;
use App\Services\KMatch\MissingNeeds;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Le ricerche dei membri che non hanno trovato nessuno, senza il nome di chi cercava. */
class MissingNeedResource extends Resource
{
    use RestrictedToAdmins;

    protected static ?string $model = KMatchMissingNeed::class;
    protected static bool $hasTitleCaseModelLabel = false;
    protected static ?string $slug = 'missing-needs';
    protected static ?string $navigationLabel = 'Chi manca in Kommunity';
    protected static ?string $modelLabel = 'ricerca senza risposta';
    protected static ?string $pluralModelLabel = 'Chi manca in Kommunity';
    protected static string|\UnitEnum|null $navigationGroup = 'Kommunity';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    public static function shouldRegisterNavigation(): bool
    {
        return Features::isOn(MissingNeeds::FLAG);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = KMatchMissingNeed::query()->whereNull('handled_at')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('region'))
            ->columns([
                TextColumn::make('need')->label('Cosa è stato cercato')->searchable()->wrap(),
                TextColumn::make('mode')->label('Tipo')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => $state === 'introduce' ? 'Chi può presentarlo' : 'Chi può aiutare'),
                TextColumn::make('region.name')->label('Zona')->placeholder('Ovunque'),
                TextColumn::make('times')->label('Quante volte')->sortable(),
                TextColumn::make('last_searched_at')->label('Ultima ricerca')->dateTime('d/m/Y')->sortable(),
            ])
            ->defaultSort('last_searched_at', 'desc')
            ->filters([
                TernaryFilter::make('handled_at')->label('Stato')->nullable()
                    ->trueLabel('Già gestite')->falseLabel('Da guardare')->placeholder('Tutte')->default(false),
            ])
            ->recordActions([
                Action::make('handled')
                    ->label('Gestita')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (KMatchMissingNeed $r) => $r->handled_at === null)
                    ->action(fn (KMatchMissingNeed $record) => $record->update(['handled_at' => now()])),
                DeleteAction::make()->iconButton()->tooltip('Elimina'),
            ])
            ->emptyStateHeading('Nessuna ricerca senza risposta')
            ->emptyStateDescription('Quando un membro cerca qualcosa e non trova nessuno, lo vedi qui.');
    }

    public static function getPages(): array
    {
        return ['index' => ListMissingNeeds::route('/')];
    }
}

<?php

namespace App\Filament\Resources\KMatchFavors;

use App\Filament\Concerns\RestrictedToAdmins;
use App\Filament\Resources\KMatchFavors\Pages\ListKMatchFavors;
use App\Models\KMatchFavor;
use App\Services\Features;
use App\Services\KMatch\ReturnFavor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** "Ricambia il favore": le richieste passate al team da chi non ha trovato nessuno da presentare. */
class KMatchFavorResource extends Resource
{
    use RestrictedToAdmins;

    protected static ?string $model = KMatchFavor::class;
    protected static bool $hasTitleCaseModelLabel = false;
    protected static ?string $slug = 'favors';
    protected static ?string $navigationLabel = 'Favori da ricambiare';
    protected static ?string $modelLabel = 'richiesta';
    protected static ?string $pluralModelLabel = 'Favori da ricambiare';
    protected static string|\UnitEnum|null $navigationGroup = 'Kommunity';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    public static function shouldRegisterNavigation(): bool
    {
        return Features::isOn(ReturnFavor::FLAG);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('outcome', KMatchFavor::TEAM);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->whereNull('handled_at')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'other']))
            ->columns([
                TextColumn::make('user.name')->label('Chi vuole ricambiare')->searchable(),
                TextColumn::make('other.name')->label('A chi trovare una persona')->searchable(),
                TextColumn::make('note')->label('Indicazioni')->placeholder('Nessuna')->wrap(),
                TextColumn::make('created_at')->label('Richiesta il')->dateTime('d/m/Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('handled_at')->label('Stato')->nullable()
                    ->trueLabel('Già gestite')->falseLabel('Da gestire')->placeholder('Tutte')->default(false),
            ])
            ->recordActions([
                Action::make('handled')
                    ->label('Gestita')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (KMatchFavor $r) => $r->handled_at === null)
                    ->action(fn (KMatchFavor $record) => $record->update(['handled_at' => now()])),
                DeleteAction::make()->iconButton()->tooltip('Elimina'),
            ])
            ->emptyStateHeading('Nessuna richiesta')
            ->emptyStateDescription('Quando un membro vuole ricambiare un favore e non trova chi presentare, lo vedi qui.');
    }

    public static function getPages(): array
    {
        return ['index' => ListKMatchFavors::route('/')];
    }
}

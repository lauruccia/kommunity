<?php

namespace App\Filament\Resources\MatchComparisons;

use App\Filament\Concerns\RestrictedToAdmins;
use App\Filament\Resources\MatchComparisons\Pages\ListMatchComparisons;
use App\Filament\Resources\MemberMatchSuggestions\MemberMatchSuggestionResource;
use App\Models\MemberMatchSuggestion;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Confronto tra il calcolo K-Match attuale e quello reciproco: qui stanno le coppie
 * che sceglierebbe solo il nuovo. Gli admin dicono se sono buone; ai membri non arriva nulla.
 */
class MatchComparisonResource extends Resource
{
    use RestrictedToAdmins;

    protected static ?string $model = MemberMatchSuggestion::class;
    protected static ?string $slug = 'match-comparisons';
    protected static ?string $navigationLabel = 'Confronto calcoli';
    protected static ?string $modelLabel = 'coppia di prova';
    protected static ?string $pluralModelLabel = 'Confronto calcoli';
    protected static string|\UnitEnum|null $navigationGroup = 'Kommunity';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    public static function shouldRegisterNavigation(): bool
    {
        return KMatchScorer::reciprocalMode() === 'compare';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::TRIAL)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['userA', 'userB', 'reviewer'])->whereIn('status', MemberMatchSuggestion::TRIALS);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('userA.name')->label('Persona')->searchable(),
                TextColumn::make('userB.name')->label('Da presentare a')->searchable(),
                TextColumn::make('score')->label('Affinità')->suffix('%')->sortable(),
                TextColumn::make('sides')->label('Quanto serve a ciascuno')
                    ->state(fn (MemberMatchSuggestion $r) => implode(' / ', array_map(fn ($v) => $v . '%', (array) ($r->result['sides'] ?? []))) ?: '—'),
                TextColumn::make('breakdown')->label('Punti')
                    ->state(fn (MemberMatchSuggestion $r) => MemberMatchSuggestionResource::breakdownText($r))->wrap(),
                TextColumn::make('reasons')->label('Motivi')
                    ->state(fn (MemberMatchSuggestion $r) => MemberMatchSuggestionResource::reasonsText($r))->wrap()->limit(200),
                TextColumn::make('status')->label('Giudizio')->badge()
                    ->formatStateUsing(fn (string $state) => self::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        MemberMatchSuggestion::TRIAL_GOOD => 'success',
                        MemberMatchSuggestion::TRIAL => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('reject_reason')->label('Motivo')
                    ->formatStateUsing(fn (?string $state) => $state ? (MemberMatchSuggestion::REJECT_REASONS[$state] ?? $state) : null)
                    ->toggleable(),
                TextColumn::make('created_at')->label('Calcolato')->dateTime('d/m/Y')->sortable(),
            ])
            ->defaultSort('score', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Giudizio')->default(MemberMatchSuggestion::TRIAL)->options(self::statuses()),
            ])
            ->recordActions([
                Action::make('good')
                    ->label('Buona coppia')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (MemberMatchSuggestion $r) => $r->status === MemberMatchSuggestion::TRIAL)
                    ->action(function (MemberMatchSuggestion $record): void {
                        app(KMatchService::class)->judgeTrial($record, auth()->id(), true);
                        Notification::make()->title('Giudizio salvato. Nessuno ha ricevuto nulla.')->success()->send();
                    }),
                Action::make('bad')
                    ->label('Non va bene')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (MemberMatchSuggestion $r) => $r->status === MemberMatchSuggestion::TRIAL)
                    ->modalDescription('La coppia non verrà proposta da nessuno dei due calcoli.')
                    ->form([
                        Select::make('reason')->label('Perché non va bene?')->options(MemberMatchSuggestion::REJECT_REASONS)->required(),
                        Textarea::make('note')->label('Nota interna (facoltativa)')->rows(2)->maxLength(500),
                    ])
                    ->action(function (MemberMatchSuggestion $record, array $data): void {
                        app(KMatchService::class)->judgeTrial($record, auth()->id(), false, $data['reason'], $data['note'] ?? null);
                        Notification::make()->title('Giudizio salvato.')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('goodSelected')
                    ->label('Buone coppie')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Salva solo il giudizio: ai membri non arriva nulla.')
                    ->action(function (Collection $records): void {
                        $done = $records->filter(fn (MemberMatchSuggestion $r) => app(KMatchService::class)->judgeTrial($r, auth()->id(), true))->count();
                        Notification::make()->title("Giudizi salvati: {$done}.")->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** @return array<string,string> */
    private static function statuses(): array
    {
        return [
            MemberMatchSuggestion::TRIAL      => 'Da giudicare',
            MemberMatchSuggestion::TRIAL_GOOD => 'Buona',
            MemberMatchSuggestion::TRIAL_BAD  => 'Non va bene',
            MemberMatchSuggestion::TRIAL_OLD  => 'Non giudicata',
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListMatchComparisons::route('/')];
    }
}

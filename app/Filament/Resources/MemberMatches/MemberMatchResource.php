<?php

namespace App\Filament\Resources\MemberMatches;

use App\Filament\Concerns\RestrictedToAdmins;
use App\Filament\Resources\MemberMatches\Pages\ListMemberMatches;
use App\Models\MemberMatch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MemberMatchResource extends Resource
{
    use RestrictedToAdmins;

    protected static ?string $model = MemberMatch::class;
    protected static ?string $navigationLabel = 'K-Match';
    protected static ?string $modelLabel = 'match';
    protected static ?string $pluralModelLabel = 'K-Match';
    protected static string|\UnitEnum|null $navigationGroup = 'Kommunity';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function statusOptions(): array
    {
        return collect([
            MemberMatch::STATUS_PROPOSED, MemberMatch::STATUS_SEEN, MemberMatch::STATUS_CONTACTED,
            MemberMatch::STATUS_BOOKED, MemberMatch::STATUS_COMPLETED, MemberMatch::STATUS_DECLINED,
            MemberMatch::STATUS_EXPIRED, MemberMatch::STATUS_NO_RESPONSE,
        ])->mapWithKeys(fn ($s) => [$s => __('kmatch.status_' . $s)])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Destinatario')->searchable(),
                TextColumn::make('matchedUser.name')->label('Presentato a')->searchable(),
                TextColumn::make('score')->label('Affinità')->suffix('%')->sortable(),
                TextColumn::make('status')->label('Stato')->badge()
                    ->formatStateUsing(fn (string $state) => self::statusOptions()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        MemberMatch::STATUS_BOOKED, MemberMatch::STATUS_COMPLETED => 'success',
                        MemberMatch::STATUS_CONTACTED => 'info',
                        MemberMatch::STATUS_DECLINED, MemberMatch::STATUS_EXPIRED => 'gray',
                        MemberMatch::STATUS_NO_RESPONSE => 'warning',
                        default => 'warning',
                    }),
                TextColumn::make('source')->label('Origine')->badge()
                    ->formatStateUsing(fn (string $state, MemberMatch $record) => match ($state) {
                        'concierge' => 'Scelto dal team',
                        'mutual' => 'Interesse reciproco',
                        'intro' => 'Presentazione',
                        default => $record->created_by ? 'Calcolato, approvato' : 'Automatico',
                    }),
                TextColumn::make('decline_reason')->label('Motivo rifiuto')
                    ->formatStateUsing(fn (?string $state) => $state ? __('kmatch.reason_' . $state) : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('feedback_rating')->label('Voto')
                    ->formatStateUsing(fn ($state) => $state ? str_repeat('★', (int) $state) : null),
                TextColumn::make('feedback_opportunity')->label('Opportunità')
                    ->formatStateUsing(fn ($state) => $state === null ? null : ($state ? 'Sì' : 'No')),
                TextColumn::make('feedback_note')->label('Nota')->limit(60)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Creato')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('expires_at')->label('Scade')->dateTime('d/m/Y')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Stato')->options(self::statusOptions()),
                SelectFilter::make('source')->label('Origine')->options(['auto' => 'Automatico', 'concierge' => 'Scelto dal team', 'mutual' => 'Interesse reciproco', 'intro' => 'Presentazione']),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemberMatches::route('/'),
        ];
    }
}

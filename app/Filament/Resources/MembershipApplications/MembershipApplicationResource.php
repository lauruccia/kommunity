<?php

namespace App\Filament\Resources\MembershipApplications;

use App\Filament\Resources\MembershipApplications\Pages\ListMembershipApplications;
use App\Models\Chapter;
use App\Models\MembershipApplication;
use App\Services\PlanetMembership;
use App\Services\Statute;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Candidature di ammissione a Kommunity (visitatori non registrati,
 * da card membro o homepage). L'admin approva — potendo cambiare il
 * Pianeta di destinazione — o rifiuta.
 *
 * All'approvazione:
 *   1. viene creato lo User (email già verificata, password casuale)
 *   2. UserObserver crea profilo + onepage
 *   3. il profilo riceve telefono/attività e il Pianeta attivo
 *   4. l'utente è iscritto al Pianeta (chapter_members)
 *   5. parte l'email di benvenuto con il link "imposta password"
 */
class MembershipApplicationResource extends Resource
{
    protected static ?string $model = MembershipApplication::class;
    protected static ?string $navigationLabel = 'Candidature ammissione';
    protected static ?string $modelLabel = 'candidatura';
    protected static ?string $pluralModelLabel = 'candidature di ammissione';
    protected static string|\UnitEnum|null $navigationGroup = 'Kommunity';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;
    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole(['super-admin', 'admin-community']) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** Badge nel menu con il conteggio delle candidature pending */
    public static function getNavigationBadge(): ?string
    {
        $count = MembershipApplication::query()->pending()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['chapter', 'presenter', 'reviewedBy', 'createdUser'])
                ->latest())
            ->columns([
                TextColumn::make('name')
                    ->label('Candidato')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (MembershipApplication $r): string => $r->email),

                TextColumn::make('applicant_type')
                    ->label('Tipo')
                    ->badge()
                    ->color(fn (MembershipApplication $r): string => $r->isCompany() ? 'info' : 'gray')
                    ->formatStateUsing(fn (MembershipApplication $r): string => $r->isCompany() ? 'Azienda' : 'Privato'),

                TextColumn::make('vat_number')
                    ->label('P.IVA')
                    ->placeholder('—')
                    ->searchable(),

                TextColumn::make('profession')
                    ->label('Professione')
                    ->limit(30)
                    ->placeholder('—'),

                TextColumn::make('phone')
                    ->label('Telefono')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('source')
                    ->label('Da')
                    ->badge()
                    ->color(fn (MembershipApplication $r): string => in_array($r->source, ['card', 'event'], true) ? 'success' : 'gray')
                    ->formatStateUsing(fn (MembershipApplication $r): string => $r->sourceLabel()),

                TextColumn::make('presenter.name')
                    ->label('Presentato da')
                    ->placeholder(fn (MembershipApplication $r): string => $r->referrer_name ?: '—')
                    ->description(fn (MembershipApplication $r): string => $r->presenter ? 'membro' : ($r->referrer_name ? 'indicato nel form' : '')),

                TextColumn::make('chapter.name')
                    ->label('Pianeta proposto')
                    ->badge()
                    ->color('info')
                    ->placeholder('—'),

                TextColumn::make('status')
                    ->label('Stato')
                    ->badge()
                    ->color(fn (MembershipApplication $r): string => $r->statusColor())
                    ->formatStateUsing(fn (MembershipApplication $r): string => $r->statusLabel()),

                TextColumn::make('statute_accepted_at')
                    ->label('Statuto accettato il')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('No')
                    ->visible(fn (): bool => Statute::isActive()),

                TextColumn::make('reviewedBy.name')
                    ->label('Revisionata da')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reviewed_at')
                    ->label('Revisionata il')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Ricevuta il')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Stato')
                    ->options([
                        'pending'  => 'In attesa',
                        'approved' => 'Approvata',
                        'rejected' => 'Rifiutata',
                    ])
                    ->default('pending'),

                SelectFilter::make('source')
                    ->label('Provenienza')
                    ->options([
                        'card' => 'Card membro',
                        'home' => 'Homepage',
                        'event' => 'Ospite di un evento',
                    ]),

                SelectFilter::make('chapter_id')
                    ->label('Pianeta')
                    ->options(fn () => Chapter::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
            ])
            ->recordActions([
                Action::make('approva')
                    ->label('Approva')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (MembershipApplication $r) => $r->status === MembershipApplication::STATUS_PENDING)
                    ->modalHeading('Approvare la candidatura?')
                    ->modalDescription(fn (MembershipApplication $r): string => 'Verrà creato l\'account per ' . $r->name . ' (' . $r->email . '), iscritto al Pianeta scelto, e il nuovo membro riceverà l\'email di benvenuto con il link per impostare la password.')
                    ->form([
                        Select::make('chapter_id')
                            ->label('Pianeta di destinazione')
                            ->options(fn () => Chapter::query()->where('is_active', true)->orderBy('name')->get()
                                ->mapWithKeys(fn (Chapter $c) => [$c->id => $c->name . ' (membri: ' . $c->occupancyLabel() . ')'])->all())
                            ->default(fn (MembershipApplication $r) => $r->chapter_id)
                            ->searchable()
                            ->required()
                            ->helperText('Precompilato con il Pianeta proposto: puoi cambiarlo prima di approvare. Puoi approvare anche se il Pianeta è al completo.'),
                    ])
                    ->action(function (MembershipApplication $record, array $data): void {
                        static::approve($record, (int) $data['chapter_id']);
                    }),

                Action::make('rifiuta')
                    ->label('Rifiuta')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (MembershipApplication $r) => $r->status === MembershipApplication::STATUS_PENDING)
                    ->modalHeading('Rifiutare la candidatura?')
                    ->form([
                        Textarea::make('rejection_reason')
                            ->label('Motivo (interno, opzionale)')
                            ->placeholder('Inserisci un motivo…'),
                        Toggle::make('send_email')
                            ->label('Invia email di cortesia al candidato')
                            ->default(true)
                            ->helperText('Un messaggio gentile che comunica che la candidatura non è stata accolta (il motivo NON viene incluso a meno che tu non attivi l\'opzione sotto).'),
                        Toggle::make('include_reason')
                            ->label('Includi il motivo nell\'email')
                            ->default(false),
                    ])
                    ->action(function (MembershipApplication $record, array $data): void {
                        app(PlanetMembership::class)->rejectApplication(
                            $record,
                            auth()->user(),
                            $data['rejection_reason'] ?? null,
                            ! empty($data['send_email']),
                            ! empty($data['include_reason']),
                        );

                        Notification::make()->title('Candidatura rifiutata.')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Approva la candidatura: crea lo User, lo iscrive al Pianeta scelto
     * e invia l'email di benvenuto con il link "imposta password".
     */
    protected static function approve(MembershipApplication $record, int $chapterId): void
    {
        try {
            $result = app(PlanetMembership::class)->approveApplication($record, $chapterId, auth()->user());
        } catch (\Throwable $e) {
            Log::error('Approvazione candidatura fallita: ' . $e->getMessage(), ['application_id' => $record->id]);
            Notification::make()->title('Errore durante l\'approvazione.')->body($e->getMessage())->danger()->send();

            return;
        }

        match ($result) {
            'approved' => Notification::make()
                ->title('Candidatura approvata.')
                ->body('Account creato e email di benvenuto inviata a ' . $record->email)
                ->success()->send(),
            'approved_no_mail' => Notification::make()
                ->title('Account creato, ma email di benvenuto NON inviata.')
                ->body('Invita il membro a usare "Password dimenticata" con la sua email: ' . $record->email)
                ->warning()->send(),
            'email_exists' => Notification::make()
                ->title('Esiste già un utente con questa email.')
                ->body('Impossibile creare l\'account: ' . $record->email)
                ->danger()->send(),
            default => Notification::make()->title('Candidatura già revisionata.')->warning()->send(),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembershipApplications::route('/'),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }
}

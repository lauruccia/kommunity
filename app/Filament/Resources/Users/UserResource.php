<?php

namespace App\Filament\Resources\Users;

use App\Enums\MemberProfileStatus;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\RelationManagers\UserPlanetsRelationManager;
use App\Models\Chapter;
use App\Models\City;
use App\Models\Region;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static ?string $model = User::class;
    protected static ?string $navigationLabel = 'Utenti';
    protected static ?string $modelLabel = 'utente';
    protected static ?string $pluralModelLabel = 'utenti';
    protected static string|\UnitEnum|null $navigationGroup = 'Utenti';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function canViewAny(): bool
{
    $user = auth()->user();

    if (! $user) {
        return false;
    }

    return $user->hasAnyRole(['super-admin', 'admin-community'])
        || $user->can('gestire-utenti');
}

    /**
     * Solo un super-admin puo' modificare o eliminare un altro super-admin.
     */
    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::canViewAny() && static::canManageTarget($record);
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::canViewAny() && static::canManageTarget($record);
    }

    protected static function canManageTarget(\Illuminate\Database\Eloquent\Model $record): bool
    {
        if (static::currentIsSuperAdmin()) {
            return true;
        }

        return ! ($record instanceof User && $record->hasRole('super-admin'));
    }

    protected static function currentIsSuperAdmin(): bool
    {
        return auth()->user()?->hasRole('super-admin') ?? false;
    }

    /**
     * Ruoli assegnabili dall'utente corrente: il ruolo super-admin
     * lo puo' dare solo un altro super-admin.
     */
    public static function assignableRolesQuery(Builder $query): Builder
    {
        return static::currentIsSuperAdmin()
            ? $query
            : $query->where('name', '!=', 'super-admin');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nome e cognome')
                ->required()
                ->maxLength(255),
            TextInput::make('email')
                ->label('Email')
                ->email()
                ->required()
                ->maxLength(255),
            TextInput::make('password')
                ->label('Password')
                ->password()
                ->revealable()
                ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->required(fn (string $operation): bool => $operation === 'create'),
            Select::make('roles')
                ->label('Ruoli')
                ->relationship('roles', 'name', fn (Builder $query) => static::assignableRolesQuery($query))
                ->multiple()
                ->preload(),
            CheckboxList::make('permissions')
                ->label('Permessi diretti')
                ->relationship('permissions', 'name')
                ->options(fn () => Permission::query()->orderBy('name')->pluck('name', 'id')->all())
                ->columns(2)
                ->bulkToggleable()
                ->searchable(),
            Toggle::make('card_label_flag')
                ->label('Card (etichetta)')
                ->helperText('Spuntala quando avviene un evento offline con questo utente (es. consegna della card fisica).'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['roles', 'permissions', 'memberProfile.city.region', 'memberProfile.region', 'memberProfile.chapter', 'planets', 'invitedBy'])
                ->withCount('invitedUsers'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),
                // ── Sempre visibili ──────────────────────────────────────────────
                TextColumn::make('memberProfile.chapter.name')
                    ->label('Pianeta')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Ruoli')
                    ->badge(),
                TextColumn::make('email_verified_at')
                    ->label('Accesso')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? 'Attivo' : 'Da attivare')
                    ->color(fn (?string $state): string => filled($state) ? 'success' : 'warning')
                    ->sortable(),
                TextColumn::make('memberProfile.status')
                    ->label('Stato profilo')
                    ->badge()
                    ->formatStateUsing(fn (MemberProfileStatus|string|null $state): string => $state instanceof MemberProfileStatus ? $state->label() : match ($state) {
                        'draft' => 'Bozza',
                        'pending_approval' => 'In approvazione',
                        'active' => 'Attivo',
                        'suspended' => 'Sospeso',
                        default => $state ?: '-',
                    })
                    ->color(fn (MemberProfileStatus|string|null $state): string => match ($state instanceof MemberProfileStatus ? $state->value : $state) {
                        'active' => 'success',
                        'pending_approval' => 'warning',
                        'suspended' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('card_label_flag')
                    ->label('Card (etichetta)')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Sì' : 'No')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),
                // ── Nascoste di default ───────────────────────────────────────────
                TextColumn::make('memberProfile.company_name')
                    ->label('Azienda')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('memberProfile.city.name')
                    ->label('Città')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('invitedBy.name')
                    ->label('Invitato da')
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('invited_users_count')
                    ->label('Invitati')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('permissions.name')
                    ->label('Permessi diretti')
                    ->badge()
                    ->limitList(3)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('memberProfile.is_active')
                    ->label('Profilo attivo')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email_verified_datetime')
                    ->label('Verificato il')
                    ->getStateUsing(fn (User $record): ?string => $record->email_verified_at?->format('d/m/Y H:i'))
                    ->placeholder('No')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('statute_accepted_at')
                    ->label('Statuto accettato il')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('No')
                    ->visible(fn (): bool => \App\Services\Statute::isActive())
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Creato il')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Ruolo')
                    ->options(fn () => Role::query()->orderBy('name')->pluck('name', 'name')->all())
                    ->query(function (Builder $query, array $data): void {
                        if (blank($data['value'] ?? null)) {
                            return;
                        }
                        $query->whereHas('roles', fn (Builder $q) => $q->where('name', $data['value']));
                    }),
                SelectFilter::make('email_verified')
                    ->label('Accesso')
                    ->options([
                        'verified'   => 'Attivo',
                        'unverified' => 'Da attivare',
                    ])
                    ->query(function (Builder $query, array $data): void {
                        match ($data['value'] ?? null) {
                            'verified'   => $query->whereNotNull('email_verified_at'),
                            'unverified' => $query->whereNull('email_verified_at'),
                            default      => null,
                        };
                    }),
                SelectFilter::make('planet_id')
                    ->label('Pianeta')
                    ->options(fn () => Chapter::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data): void {
                        if (blank($data['value'] ?? null)) {
                            return;
                        }

                        $query->whereHas('planets', fn (Builder $planetQuery) =>
                            $planetQuery->where('chapters.id', $data['value'])
                        );
                    }),
                SelectFilter::make('city_id')
                    ->label('Citta')
                    ->options(fn () => City::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data): void {
                        if (blank($data['value'] ?? null)) {
                            return;
                        }

                        $query->whereHas('memberProfile', fn (Builder $profileQuery) =>
                            $profileQuery->where('city_id', $data['value'])
                        );
                    }),
                SelectFilter::make('region_id')
                    ->label('Regione')
                    ->options(fn () => Region::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data): void {
                        if (blank($data['value'] ?? null)) {
                            return;
                        }

                        $query->whereHas('memberProfile', fn (Builder $profileQuery) =>
                            $profileQuery
                                ->where('region_id', $data['value'])
                                ->orWhereHas('city', fn (Builder $cityQuery) =>
                                    $cityQuery->where('region_id', $data['value'])
                                )
                        );
                    }),
                TernaryFilter::make('card_label_flag')
                    ->label('Card (etichetta)')
                    ->placeholder('Tutti')
                    ->trueLabel('Sì')
                    ->falseLabel('No'),
            ])
            ->recordActions([
                Action::make('activateUser')
                    ->label('Attiva')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->visible(fn (User $record): bool => blank($record->email_verified_at) && (auth()->user()?->can('gestire-utenti') ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Attivare questo utente?')
                    ->modalDescription('L\'utente verrà sbloccato manualmente anche senza email SMTP.')
                    ->action(function (User $record): void {
                        $record->forceFill([
                            'email_verified_at' => now(),
                        ])->save();

                        $record->memberProfile()?->update([
                            'is_active' => true,
                            'status' => MemberProfileStatus::Active,
                        ]);
                    }),
                EditAction::make(),
                Action::make('impersona')
                    ->label('Impersona')
                    ->icon(Heroicon::OutlinedIdentification)
                    ->color('gray')
                    ->visible(fn (User $record): bool =>
                        (auth()->user()?->hasRole('super-admin') ?? false)
                        && ! $record->hasRole('super-admin')
                        && ! auth()->user()?->is($record)
                    )
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => 'Impersonare ' . $record->name . '?')
                    ->modalDescription('Accederai all\'area utenti come questo utente. Un banner giallo in cima alla pagina ti permetterà di uscire.')
                    ->action(function (User $record): void {
                        $adminId = auth()->id();
                        session()->forget('password_hash_web');
                        \Illuminate\Support\Facades\Auth::login($record);
                        session()->put('impersonating_admin_id', $adminId);
                    })
                    ->successRedirectUrl(fn (): string => route('dashboard')),
                Action::make('toggleCardLabel')
                    ->label(fn (User $record): string => $record->card_label_flag ? 'Rimuovi flag Card' : 'Flag Card (etichetta)')
                    ->icon(fn (User $record): Heroicon => $record->card_label_flag ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckCircle)
                    ->color(fn (User $record): string => $record->card_label_flag ? 'gray' : 'success')
                    ->visible(fn (): bool => auth()->user()?->can('gestire-utenti') ?? false)
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => $record->card_label_flag ? 'Rimuovere il flag Card (etichetta)?' : 'Flaggare Card (etichetta)?')
                    ->modalDescription('Usa questo flag per segnare che è avvenuto un evento offline (es. consegna della card fisica) con questo utente.')
                    ->action(fn (User $record) => $record->update(['card_label_flag' => ! $record->card_label_flag])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('attivaUtenti')
                        ->label('Attiva utenti')
                        ->icon(Heroicon::OutlinedCheckBadge)
                        ->color('success')
                        ->visible(fn () => auth()->user()?->can('gestire-utenti') ?? false)
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            foreach ($records as $record) {
                                if (filled($record->email_verified_at)) {
                                    continue;
                                }

                                $record->forceFill([
                                    'email_verified_at' => now(),
                                ])->save();

                                $record->memberProfile()?->update([
                                    'is_active' => true,
                                    'status' => MemberProfileStatus::Active,
                                ]);
                            }
                        }),
                    BulkAction::make('assegnaRuoloMassivo')
                        ->label('Assegna ruolo')
                        ->icon(Heroicon::OutlinedShieldCheck)
                        ->visible(fn () => auth()->user()?->can('assegnare-ruoli') ?? false)
                        ->form([
                            Select::make('role')
                                ->label('Ruolo')
                                ->options(fn () => static::assignableRolesQuery(Role::query())->orderBy('name')->pluck('name', 'name')->all())
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            // Difesa lato server: le opzioni della select non bastano
                            if ($data['role'] === 'super-admin' && ! static::currentIsSuperAdmin()) {
                                abort(403);
                            }

                            foreach ($records as $record) {
                                $record->assignRole($data['role']);
                            }
                        }),
                    DeleteBulkAction::make()
                        // I super-admin selezionati vengono saltati se chi elimina non e' super-admin
                        ->authorizeIndividualRecords(fn (User $record): bool => static::canDelete($record)),
                    BulkAction::make('exportCsv')
                        ->label('Esporta CSV')
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->color('info')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): \Symfony\Component\HttpFoundation\StreamedResponse {
                            $filename = 'utenti_' . now()->format('Ymd_His') . '.csv';
                            return response()->streamDownload(function () use ($records): void {
                                $handle = fopen('php://output', 'w');
                                fputcsv($handle, ['ID', 'Nome', 'Email', 'Pianeta', 'Ruoli', 'Stato', 'Professione', 'Città', 'Card (etichetta)', 'Registrato il']);
                                foreach ($records as $user) {
                                    fputcsv($handle, [
                                        $user->id,
                                        $user->name,
                                        $user->email,
                                        $user->memberProfile?->chapter?->name ?? '',
                                        $user->roles->pluck('name')->implode(', '),
                                        filled($user->email_verified_at) ? 'Attivo' : 'Da attivare',
                                        $user->memberProfile?->profession?->name ?? '',
                                        $user->memberProfile?->city?->name ?? '',
                                        $user->card_label_flag ? 'Sì' : 'No',
                                        $user->created_at?->format('d/m/Y H:i') ?? '',
                                    ]);
                                }
                                fclose($handle);
                            }, $filename, ['Content-Type' => 'text/csv']);
                        }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            UserPlanetsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}

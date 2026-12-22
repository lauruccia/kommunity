<?php

namespace App\Filament\Resources\Chapters\RelationManagers;

use App\Models\PlanetRole;
use App\Models\User;
use App\Support\PlanetAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class ChapterLeadersRelationManager extends RelationManager
{
    protected static string $relationship = 'leaders';

    protected static ?string $title = 'Leader';

    protected static ?string $label = 'Leader';

    protected static ?string $pluralLabel = 'Leader';

    /** @return array<string> */
    private function leaderPermissions(User $leader): array
    {
        $row = DB::table('chapter_leaders')
            ->where('chapter_id', $this->getOwnerRecord()->id)
            ->where('user_id', $leader->id)
            ->first();
        $stored = $row->permissions ?? null;

        return $stored === null ? PlanetAccess::ALL : (array) json_decode($stored, true);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('leader_permissions')
                    ->label('Permessi')
                    ->state(function (User $record): string {
                        $granted = $this->leaderPermissions($record);

                        return match (true) {
                            count($granted) === count(PlanetAccess::ALL) => 'Tutti',
                            $granted === [] => 'Nessuno',
                            default => implode(', ', array_intersect_key(PlanetRole::leaderPermissions(), array_flip($granted))),
                        };
                    })
                    ->wrap(),
            ])
            ->headerActions([
                Action::make('aggiungi_leader')
                    ->label('Aggiungi leader')
                    ->icon('heroicon-o-user-plus')
                    ->modalHeading('Aggiungi leader al Pianeta')
                    ->form([
                        Select::make('user_id')
                            ->label('Utente')
                            ->options(function () {
                                $chapterId = $this->getOwnerRecord()->id;

                                // Esclude chi è già leader di questo pianeta
                                $alreadyLeader = DB::table('chapter_leaders')
                                    ->where('chapter_id', $chapterId)
                                    ->pluck('user_id');

                                return User::query()
                                    ->whereNotIn('id', $alreadyLeader)
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (User $u) => [
                                        $u->id => $u->name . ' (' . $u->email . ')',
                                    ]);
                            })
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $chapterId = $this->getOwnerRecord()->id;
                        $userId    = $data['user_id'];

                        // Aggiunge come leader
                        DB::table('chapter_leaders')->insertOrIgnore([
                            'chapter_id' => $chapterId,
                            'user_id'    => $userId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        // Aggiunge automaticamente come membro attivo del Pianeta
                        DB::table('chapter_members')->updateOrInsert(
                            ['chapter_id' => $chapterId, 'user_id' => $userId],
                            [
                                'status'     => 'active',
                                'joined_at'  => now(),
                                'updated_at' => now(),
                                'created_at' => now(),
                            ]
                        );

                        // Imposta il pianeta come attivo sul profilo, se non ne ha uno
                        $profile = \App\Models\MemberProfile::query()->where('user_id', $userId)->first();
                        if ($profile && ! $profile->active_chapter_id) {
                            $profile->updateWithAdminOverride(['active_chapter_id' => $chapterId]);
                        }

                        Notification::make()
                            ->title('Leader aggiunto al Pianeta e iscritto come utente.')
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('permessi')
                    ->label('Permessi')
                    ->icon('heroicon-o-key')
                    ->modalHeading(fn (User $record): string => 'Cosa può fare ' . $record->name)
                    ->modalDescription('Vale solo per questo Pianeta. Il leader lavora dalla pagina "Gestione Pianeta" del sito.')
                    ->fillForm(fn (User $record): array => ['permissions' => $this->leaderPermissions($record)])
                    ->form([
                        CheckboxList::make('permissions')
                            ->label('Permessi')
                            ->options(PlanetRole::leaderPermissions())
                            ->bulkToggleable()
                            ->helperText('Se il leader ha anche un ruolo nel Pianeta, si sommano i permessi di quel ruolo.'),
                    ])
                    ->action(function (User $record, array $data): void {
                        DB::table('chapter_leaders')
                            ->where('chapter_id', $this->getOwnerRecord()->id)
                            ->where('user_id', $record->id)
                            ->update([
                                'permissions' => json_encode(array_values($data['permissions'] ?? [])),
                                'updated_at' => now(),
                            ]);

                        Notification::make()->title('Permessi aggiornati.')->success()->send();
                    }),

                Action::make('rimuovi_leader')
                    ->label('Rimuovi')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Rimuovere il leader?')
                    ->modalDescription('L\'utente non verrà eliminato, perderà solo il ruolo di leader in questo Pianeta.')
                    ->action(function (User $record): void {
                        DB::table('chapter_leaders')
                            ->where('chapter_id', $this->getOwnerRecord()->id)
                            ->where('user_id', $record->id)
                            ->delete();

                        // Anche il vecchio campo "Leader principale" dà i poteri di leader
                        $this->getOwnerRecord()->newQuery()
                            ->whereKey($this->getOwnerRecord()->id)
                            ->where('leader_id', $record->id)
                            ->update(['leader_id' => null]);

                        Notification::make()
                            ->title('Leader rimosso dal Pianeta.')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }
}

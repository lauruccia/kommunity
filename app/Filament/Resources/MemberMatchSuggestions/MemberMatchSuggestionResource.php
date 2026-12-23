<?php

namespace App\Filament\Resources\MemberMatchSuggestions;

use App\Filament\Concerns\RestrictedToAdmins;
use App\Filament\Resources\MemberMatchSuggestions\Pages\ListMemberMatchSuggestions;
use App\Models\MemberMatchSuggestion;
use App\Models\User;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * K-Match con approvazione admin: le coppie calcolate restano qui finché
 * un admin non le approva (allora i due membri ricevono il match) o le scarta.
 */
class MemberMatchSuggestionResource extends Resource
{
    use RestrictedToAdmins;

    protected static ?string $model = MemberMatchSuggestion::class;
    protected static ?string $navigationLabel = 'Match da approvare';
    protected static ?string $modelLabel = 'match da approvare';
    protected static ?string $pluralModelLabel = 'Match da approvare';
    protected static string|\UnitEnum|null $navigationGroup = 'Kommunity';
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    private const CRITERIA = [
        'profession' => 'Professioni', 'clients' => 'Clienti', 'territory' => 'Territorio',
        'sector' => 'Settore', 'goals' => 'Obiettivi', 'reliability' => 'Affidabilità',
        'mutual' => 'Si cercano a vicenda', 'goal' => 'Obiettivo della settimana',
        'introductions' => 'Persone da presentare',
        'learning' => 'Voti e rifiuti precedenti',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = MemberMatchSuggestion::query()->pending()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Dettaglio punti del calcolo, per capire da dove arriva la percentuale. */
    public static function breakdownText(MemberMatchSuggestion $s): string
    {
        $b = (array) ($s->result['breakdown'] ?? []);

        return collect(self::CRITERIA)
            ->filter(fn ($label, $key) => (int) ($b[$key] ?? 0) !== 0)
            ->map(fn ($label, $key) => $label . ' ' . (int) $b[$key])
            ->implode(' · ') ?: '—';
    }

    /**
     * Motivi così come li leggerebbe la prima persona ('a') o la seconda ('b').
     *
     * @return array<int,string>
     */
    public static function reasons(MemberMatchSuggestion $s, string $side = 'a'): array
    {
        $name = self::firstName($side === 'a' ? $s->userB : $s->userA);

        return collect((array) ($s->result['reasons_' . $side] ?? []))
            ->map(fn ($r) => __('kmatch.reason_' . ($r['key'] ?? ''), array_merge(['name' => $name], (array) ($r['params'] ?? []))))
            ->reject(fn ($t) => str_starts_with($t, 'kmatch.'))
            ->values()->all();
    }

    /** Gli stessi motivi in forma breve, per l'elenco: "Anna cerca Avvocato · Bruno cerca Commercialista". */
    public static function shortReasons(MemberMatchSuggestion $s): string
    {
        $a = self::firstName($s->userA);
        $b = self::firstName($s->userB);

        return collect((array) ($s->result['reasons_a'] ?? []))
            ->map(function ($r) use ($a, $b): ?string {
                $p = (array) ($r['params'] ?? []);

                return match ($r['key'] ?? '') {
                    'you_seek'       => "{$a} cerca " . ($p['profession'] ?? ''),
                    'seeks_you'      => "{$b} cerca " . ($p['profession'] ?? ''),
                    'you_seek_near'  => "{$a} cerca un ambito vicino a " . ($p['profession'] ?? ''),
                    'seeks_near'     => "{$b} cerca un ambito vicino a " . ($p['profession'] ?? ''),
                    'complementary'  => 'mestieri che si completano',
                    'weekly_goal'    => "obiettivo della settimana di {$a}: " . ($p['goal'] ?? ''),
                    'goals'          => "obiettivi di {$a}: " . ($p['words'] ?? ''),
                    'seeks_offer'    => "obiettivi di {$b}: " . ($p['words'] ?? ''),
                    'shared_clients' => 'stessi clienti: ' . ($p['types'] ?? ''),
                    'same_city'      => 'entrambi a ' . ($p['city'] ?? ''),
                    'same_province'  => 'stessa provincia: ' . ($p['province'] ?? ''),
                    'same_region'    => 'stessa regione: ' . ($p['region'] ?? ''),
                    'same_sector'    => 'stesso settore: ' . ($p['sector'] ?? ''),
                    default          => null,
                };
            })
            ->filter()->implode(' · ') ?: '—';
    }

    private static function firstName(?User $user): string
    {
        return explode(' ', trim((string) $user?->name))[0] ?: '—';
    }

    /** Colonne uguali in "Match da approvare" e "Confronto calcoli": righe basse, il resto è nel dettaglio. */
    public static function pairColumns(): array
    {
        return [
            TextColumn::make('userA.name')->label('Persona')->searchable()->weight('medium')
                ->description(fn (MemberMatchSuggestion $r) => Str::limit((string) $r->userA?->memberProfile?->profession?->name, 34)),
            TextColumn::make('userB.name')->label('Da presentare a')->searchable()->weight('medium')
                ->description(fn (MemberMatchSuggestion $r) => Str::limit((string) $r->userB?->memberProfile?->profession?->name, 34)),
            TextColumn::make('score')->label('Affinità')->suffix('%')->badge()->color('gray')->sortable(),
            TextColumn::make('reasons')->label('Perché')
                ->state(fn (MemberMatchSuggestion $r) => self::shortReasons($r))
                ->wrap()->lineClamp(2)->size('sm')->extraAttributes(['style' => 'min-width:18rem']),
        ];
    }

    /** Si apre cliccando la riga: punti e motivi completi per entrambe le persone. */
    public static function detailsAction(): Action
    {
        return Action::make('details')
            ->label('Dettagli')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->iconButton()
            ->modalHeading(fn (MemberMatchSuggestion $record) => $record->userA?->name . ' e ' . $record->userB?->name)
            ->modalContent(fn (MemberMatchSuggestion $record) => view('filament.match-details', [
                'record'   => $record,
                'nameA'    => self::firstName($record->userA),
                'nameB'    => self::firstName($record->userB),
                'sides'    => $record->result['sides'] ?? null,
                'points'   => self::breakdownText($record),
                'reasonsA' => self::reasons($record, 'a'),
                'reasonsB' => self::reasons($record, 'b'),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Chiudi');
    }

    private static function approve(MemberMatchSuggestion $record, ?string $note): bool
    {
        return app(KMatchService::class)->approveSuggestion($record, auth()->id(), $note) !== null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['userA.memberProfile.profession', 'userB.memberProfile.profession', 'reviewer'])
            ->whereNotIn('status', MemberMatchSuggestion::TRIALS); // quelle di prova stanno in "Confronto calcoli"
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ...self::pairColumns(),
                TextColumn::make('confronto')->label('Calcolo reciproco')
                    ->state(fn (MemberMatchSuggestion $r) => isset($r->result['confronto'])
                        ? $r->result['confronto']['score'] . '%' . (($r->result['confronto']['selected'] ?? false) ? ' · la sceglie' : ' · non la sceglie')
                        : '—')
                    ->visible(fn () => KMatchScorer::reciprocalMode() === 'compare'),
                TextColumn::make('source')->label('Origine')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'replacement' ? 'Sostituto' : 'Settimanale'),
                TextColumn::make('status')->label('Stato')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        MemberMatchSuggestion::APPROVED => 'Approvato',
                        MemberMatchSuggestion::REJECTED => 'Scartato',
                        MemberMatchSuggestion::CANCELLED => 'Annullato',
                        default => 'Da approvare',
                    })
                    ->color(fn (string $state) => match ($state) {
                        MemberMatchSuggestion::APPROVED => 'success',
                        MemberMatchSuggestion::REJECTED, MemberMatchSuggestion::CANCELLED => 'gray',
                        default => 'warning',
                    })
                    ->description(fn (MemberMatchSuggestion $r) => $r->reject_reason ? (MemberMatchSuggestion::REJECT_REASONS[$r->reject_reason] ?? $r->reject_reason) : null),
                TextColumn::make('admin_note')->label('Nota')->limit(60)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reviewer.name')->label('Deciso da')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Calcolato')->dateTime('d/m/Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('score', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Stato')->default(MemberMatchSuggestion::PENDING)->options([
                    MemberMatchSuggestion::PENDING  => 'Da approvare',
                    MemberMatchSuggestion::APPROVED => 'Approvati',
                    MemberMatchSuggestion::REJECTED => 'Scartati',
                    MemberMatchSuggestion::CANCELLED => 'Annullati',
                ]),
                SelectFilter::make('reject_reason')->label('Motivo scarto')->options(MemberMatchSuggestion::REJECT_REASONS),
            ])
            ->recordAction('details')
            ->recordActions([
                self::detailsAction(),
                Action::make('approve')
                    ->label('Approva e invia')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (MemberMatchSuggestion $r) => $r->status === MemberMatchSuggestion::PENDING)
                    ->modalDescription('I due membri ricevono il match K-Match (email, notifica e campanella).')
                    ->form([
                        Textarea::make('note')->label('Messaggio del team (facoltativo)')->rows(2)->maxLength(300)
                            ->helperText('Compare come primo motivo, es. "Vi presentiamo perché state lavorando entrambi sul turismo".'),
                    ])
                    ->action(function (MemberMatchSuggestion $record, array $data): void {
                        if (self::approve($record, $data['note'] ?? null)) {
                            Notification::make()->title('Match approvato e inviato a entrambi.')->success()->send();
                        } elseif ($record->status === MemberMatchSuggestion::CANCELLED) {
                            Notification::make()->title('Match annullato, nessuno ha ricevuto nulla.')
                                ->body($record->admin_note)->warning()->persistent()->send();
                        } else {
                            Notification::make()->title('Questo suggerimento era già stato deciso.')->warning()->send();
                        }
                    }),
                Action::make('reject')
                    ->label('Scarta')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (MemberMatchSuggestion $r) => $r->status === MemberMatchSuggestion::PENDING)
                    ->modalDescription('La coppia non verrà più proposta. Il motivo ci aiuta a capire dove il calcolo sbaglia.')
                    ->form([
                        Select::make('reason')->label('Perché non va bene?')->options(MemberMatchSuggestion::REJECT_REASONS)->required(),
                        Textarea::make('note')->label('Nota interna (facoltativa)')->rows(2)->maxLength(500),
                        Toggle::make('alternative')->label('Cerca subito un\'altra persona per lei/lui')->default(true),
                    ])
                    ->action(function (MemberMatchSuggestion $record, array $data): void {
                        $new = app(KMatchService::class)->rejectSuggestion(
                            $record, auth()->id(), $data['reason'], $data['note'] ?? null, (bool) ($data['alternative'] ?? false)
                        );
                        Notification::make()
                            ->title($new > 0 ? 'Scartato. C\'è un nuovo suggerimento da approvare.' : 'Scartato.')
                            ->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('approveSelected')
                    ->label('Approva e invia i selezionati')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Ogni coppia selezionata riceve il match K-Match.')
                    ->action(function (Collection $records): void {
                        $records = $records->filter(fn (MemberMatchSuggestion $r) => $r->status === MemberMatchSuggestion::PENDING);
                        $done = $records->filter(fn (MemberMatchSuggestion $r) => self::approve($r, null))->count();
                        $cancelled = $records->filter(fn (MemberMatchSuggestion $r) => $r->status === MemberMatchSuggestion::CANCELLED);
                        $notice = Notification::make()->title("Approvati e inviati: {$done}." . ($cancelled->isNotEmpty() ? " Annullati: {$cancelled->count()}." : ''));
                        $cancelled->isNotEmpty()
                            ? $notice->body($cancelled->pluck('admin_note')->implode(' '))->warning()->persistent()->send()
                            : $notice->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMemberMatchSuggestions::route('/'),
        ];
    }
}

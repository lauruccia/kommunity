<?php

namespace App\Filament\Resources\FeatureFlags;

use App\Filament\Resources\FeatureFlags\Pages\ListFeatureFlags;
use App\Models\FeatureFlag;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Filament\Concerns\RestrictedToAdmins;

class FeatureFlagResource extends Resource
{
    use RestrictedToAdmins;

    protected static ?string $model = FeatureFlag::class;

    protected static ?string $navigationLabel = 'Feature Flags';
    protected static ?string $modelLabel       = 'Feature flag';
    protected static ?string $pluralModelLabel = 'Feature flag';
    protected static string|\UnitEnum|null $navigationGroup = 'Sistema';
    protected static ?int $navigationSort = 90;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identità')
                ->columns(2)
                ->schema([
                    TextInput::make('key')
                        ->required()
                        ->disabled()      // La key non si modifica una volta creata
                        ->dehydrated()
                        ->maxLength(64)
                        ->helperText('Identificatore tecnico (non modificabile).'),
                    TextInput::make('name')
                        ->required()
                        ->maxLength(160),
                    TextInput::make('group')
                        ->required()
                        ->maxLength(64)
                        ->helperText('Gruppo logico per ordinare la lista (engagement, payments, ai, ecc.).'),
                    TextInput::make('display_order')
                        ->numeric()
                        ->default(100),
                ]),

            Section::make('Comportamento')
                ->schema([
                    Toggle::make('is_enabled')
                        ->label('Funzionalità attiva')
                        ->helperText('Quando spento, il codice gated da Features::enabled(\'key\') torna false.')
                        ->onColor('success'),
                    Textarea::make('description')
                        ->rows(3)
                        ->maxLength(500),
                    KeyValue::make('settings')
                        ->keyLabel('Chiave')
                        ->valueLabel('Valore')
                        ->reorderable()
                        ->helperText(fn ($record) => $record?->key === 'ai_matching'
                            ? 'Pesi dell\'affinità K-Match (anche nella directory): peso_professione (default 35), peso_clienti (20), peso_territorio (15), peso_settore (10), peso_obiettivi (10), peso_affidabilita (10). Contano in proporzione tra loro (la percentuale resta su 100); 0 = criterio ignorato. Altre chiavi: min_score, per_run, max_open, expire_days, reminder_days, require_subscription. calcolo_migliorato = 1 accende il calcolo nuovo (riconosce SEO, HR, AI e singolari/plurali, premia chi si cerca a vicenda). leggi_profili = 1 legge anche la bio, riconosce lo stesso ambito detto con parole diverse, abbina i mestieri che si completano e mette da parte i concorrenti (accende anche calcolo_migliorato; nessun testo esce dal sito). impara_dai_voti = 1 tiene conto di voti, rifiuti e scarti: chi risponde "è un concorrente" non riceve più quella professione, i voti alti e bassi spostano i punti, le coppie scartate dal team come concorrenti bloccano le due professioni (si riammettono da Match da approvare). calcolo_reciproco = confronto fa girare il nuovo calcolo accanto a quello attuale senza inviare nulla (serve approvazione_admin = 1; risultati in Confronto calcoli); = 1 lo usa al posto di quello attuale, anche per le percentuali. pubblico = admin oppure volontari limita K-Match a quelle persone.'
                            : 'Configurazione per-feature accessibile via Features::settings(\'key\') (es. provider AI, prezzo Stripe, dominio Jitsi…). Per provare una funzione prima di aprirla a tutti: pubblico = admin (solo gli admin) oppure volontari (gli admin e le persone nella chiave volontari: email separate da virgola).'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('display_order')
            ->columns([
                TextColumn::make('group')->label('Gruppo')->badge()->sortable(),
                TextColumn::make('name')->label('Nome')->searchable()->sortable()->weight('bold'),
                TextColumn::make('key')->label('Key')->copyable()->fontFamily('mono')->size('xs'),
                IconColumn::make('is_enabled')->label('Attivo')->boolean(),
                TextColumn::make('description')->limit(60)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Aggiornato')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('group')
                    ->options(fn () => FeatureFlag::query()
                        ->select('group')->distinct()->pluck('group', 'group')->all()),
                SelectFilter::make('is_enabled')
                    ->options([1 => 'Attive', 0 => 'Disattive']),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeatureFlags::route('/'),
        ];
    }
}

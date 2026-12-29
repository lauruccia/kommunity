<?php

namespace App\Filament\Resources\MemberMatchSuggestions\Pages;

use App\Filament\Resources\MemberMatchSuggestions\MemberMatchSuggestionResource;
use App\Models\MemberMatch;
use App\Models\MemberMatchSuggestion;
use App\Services\KMatch\KMatchLearning;
use App\Services\KMatch\KMatchService;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class ListMemberMatchSuggestions extends ListRecords
{
    protected static string $resource = MemberMatchSuggestionResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * Riepilogo per affinare il calcolo: quanti suggerimenti il team approva,
     * i motivi di scarto più frequenti e il voto medio dei match per origine.
     */
    public function getSubheading(): ?string
    {
        $service = app(KMatchService::class);
        if (! $service->needsApproval()) {
            return 'Approvazione spenta: i K-Meet calcolati arrivano subito ai membri. Per attivarla: Feature flags › ai_matching › approvazione_admin = 1.';
        }

        $pending = MemberMatchSuggestion::query()->pending()->count();
        $approved = MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::APPROVED)->count();
        $rejected = MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::REJECTED)->count();
        $decided = $approved + $rejected;

        $line = sprintf('Da approvare: %d · Approvati: %d · Scartati: %d', $pending, $approved, $rejected);
        if ($decided > 0) {
            $line .= sprintf(' · Il calcolo azzecca il %d%%', (int) round(100 * $approved / $decided));
        }

        $top = MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::REJECTED)->whereNotNull('reject_reason')
            ->selectRaw('reject_reason, COUNT(*) as c')->groupBy('reject_reason')->orderByDesc('c')->limit(2)
            ->pluck('c', 'reject_reason');
        if ($top->isNotEmpty()) {
            $line .= ' · Scarti più frequenti: ' . $top->map(fn ($c, $r) => (MemberMatchSuggestion::REJECT_REASONS[$r] ?? $r) . " ({$c})")->implode(', ');
        }

        $avg = fn (string $source) => MemberMatch::query()->where('source', $source)->whereNotNull('feedback_rating')->avg('feedback_rating');
        $auto = $avg('auto');
        $concierge = $avg('concierge');
        if ($auto || $concierge) {
            $fmt = fn ($v) => $v ? number_format((float) $v, 1, ',', '') . '/5' : '—';
            $line .= ' · Voto medio dei membri: calcolati ' . $fmt($auto) . ', scelti dal team ' . $fmt($concierge);
        }

        return $line;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('runNow')
                ->label('Prepara suggerimenti ora')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Esegue subito il calcolo (rispetta la frequenza scelta da ogni membro). Con l\'approvazione attiva nessuno riceve nulla finché non approvi.')
                ->visible(fn () => KMatchService::enabled())
                ->action(function (): void {
                    $run = app(KMatchService::class)->run();
                    Notification::make()
                        ->title("Calcolo fatto: {$run->pairs_created} nuove coppie su {$run->users_considered} membri.")
                        ->success()->send();
                }),
            Action::make('blockedProfessions')
                ->label('Professioni che non si abbinano')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('gray')
                ->visible(fn () => KMatchLearning::enabled())
                ->modalHeading('Professioni che non si abbinano')
                ->modalDescription('Nascono quando scarti una coppia con "Sono concorrenti" o quando 3 membri diversi lo segnalano. Spunta quelle da riammettere.')
                ->modalSubmitActionLabel('Riammetti le scelte')
                ->schema(fn (): array => ($blocked = KMatchLearning::load()->blockedLabels()) === []
                    ? [Text::make('Per ora nessuna: tutte le professioni diverse possono essere abbinate.')]
                    : [CheckboxList::make('pairs')->hiddenLabel()->options($blocked)])
                ->action(function (array $data): void {
                    if (empty($data['pairs'])) {
                        return;
                    }
                    KMatchLearning::readmit($data['pairs']);
                    Notification::make()->title('Riammesse: dal prossimo calcolo possono essere abbinate.')->success()->send();
                }),
        ];
    }
}

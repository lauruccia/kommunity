<?php

namespace App\Filament\Resources\MemberMatches\Pages;

use App\Filament\Resources\MemberMatches\MemberMatchResource;
use App\Filament\Resources\MemberMatches\Widgets\IntroductionFunnelWidget;
use App\Filament\Resources\MemberMatches\Widgets\MatchFunnelWidget;
use App\Models\MemberMatch;
use App\Models\User;
use App\Services\KMatch\KMatchService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListMemberMatches extends ListRecords
{
    protected static string $resource = MemberMatchResource::class;

    /** Statistiche in testa alla pagina (una riga per coppia = conteggio sui destinatari). */
    public function getSubheading(): ?string
    {
        $total = MemberMatch::query()->count();
        if ($total === 0) {
            return KMatchService::enabled()
                ? (app(KMatchService::class)->needsApproval()
                    ? 'Nessun K-Meet ancora. Il lunedì alle 8:00 il calcolo prepara i suggerimenti in "K-Meet da approvare".'
                    : 'Nessun K-Meet ancora. Il calcolo automatico gira il lunedì alle 8:00.')
                : 'K-Meet è spento: accendilo da Feature flags › ai_matching.';
        }

        $engaged = MemberMatch::query()->whereIn('status', MemberMatch::ENGAGED_STATUSES)->count();
        $booked = MemberMatch::query()->whereNotNull('one_to_one_request_id')->count();
        $opportunities = MemberMatch::query()->where('feedback_opportunity', true)->count();
        $avg = MemberMatch::query()->whereNotNull('feedback_rating')->avg('feedback_rating');

        $valueLine = '';
        if (\App\Services\Features::enabled('kmatch_value')) {
            $v = app(\App\Services\KMatch\KMatchValue::class)->global();
            $valueLine = sprintf(' · Valore generato: € %s da %d referenze', number_format($v['value'], 0, ',', '.'), $v['count']);
        }

        return $this->statsLine($total, $engaged, $booked, $opportunities, $avg) . $valueLine;
    }

    private function statsLine(int $total, int $engaged, int $booked, int $opportunities, $avg): string
    {
        return sprintf(
            'K-Meet proposti: %d · Contattati o incontrati: %d%% · Con One-to-One: %d%% · Opportunità nate: %d · Voto medio: %s',
            $total,
            (int) round(100 * $engaged / $total),
            (int) round(100 * $booked / $total),
            $opportunities,
            $avg ? number_format((float) $avg, 1, ',', '') . '/5' : '—',
        );
    }

    protected function getHeaderWidgets(): array
    {
        return [MatchFunnelWidget::class, IntroductionFunnelWidget::class];
    }

    protected function getHeaderActions(): array
    {
        $userOptions = fn (string $search): array => User::query()
            ->where('name', 'like', '%' . $search . '%')
            ->orWhere('email', 'like', '%' . $search . '%')
            ->limit(20)->pluck('name', 'id')->all();

        return [
            Action::make('concierge')
                ->label('Presenta due persone')
                ->icon(Heroicon::OutlinedUserPlus)
                ->modalDescription('Presenta tu due persone: ricevono entrambe la notifica K-Meet con la motivazione "scelto dal team".')
                ->form([
                    Select::make('user_a')->label('Prima persona')->searchable()->required()
                        ->getSearchResultsUsing($userOptions)
                        ->getOptionLabelUsing(fn ($value) => User::find($value)?->name),
                    Select::make('user_b')->label('Seconda persona')->searchable()->required()->different('user_a')
                        ->getSearchResultsUsing($userOptions)
                        ->getOptionLabelUsing(fn ($value) => User::find($value)?->name),
                    Textarea::make('note')->label('Messaggio del team (facoltativo)')->rows(2)->maxLength(300)
                        ->helperText('Compare come primo motivo nel K-Meet, es. "Vi presentiamo perché cercate entrambi clienti nel turismo".'),
                ])
                ->action(function (array $data): void {
                    $a = User::findOrFail($data['user_a']);
                    $b = User::findOrFail($data['user_b']);
                    app(KMatchService::class)->createConciergePair($a, $b, auth()->id(), $data['note'] ?? null);
                    Notification::make()->title('K-Meet creato e notificato a entrambi.')->success()->send();
                }),
            Action::make('runNow')
                ->label('Calcola ora')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn () => app(KMatchService::class)->needsApproval()
                    ? 'Esegue subito il calcolo: le coppie vanno in "K-Meet da approvare" e nessuno riceve nulla finché non le approvi.'
                    : 'Esegue subito il calcolo settimanale (rispetta la frequenza scelta da ogni utente) e invia le notifiche.')
                ->visible(fn () => KMatchService::enabled())
                ->action(function (): void {
                    $run = app(KMatchService::class)->run();
                    Notification::make()
                        ->title("Calcolo fatto: {$run->pairs_created} nuove coppie su {$run->users_considered} utenti.")
                        ->success()->send();
                }),
        ];
    }
}

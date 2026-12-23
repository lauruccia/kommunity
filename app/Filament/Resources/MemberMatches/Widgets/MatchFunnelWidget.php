<?php

namespace App\Filament\Resources\MemberMatches\Widgets;

use App\Services\KMatch\KMatchFunnel;
use Filament\Widgets\Widget;

/** Il percorso dei match in cinque numeri, sopra l'elenco dei K-Match. */
class MatchFunnelWidget extends Widget
{
    protected string $view = 'filament.match-funnel';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $funnel = app(KMatchFunnel::class);

        return [
            'periods' => [
                'Ultimi 90 giorni' => $funnel->count(now()->subDays(90)),
                'Da sempre'        => $funnel->count(),
            ],
            'silent' => $funnel->silent(),
        ];
    }
}

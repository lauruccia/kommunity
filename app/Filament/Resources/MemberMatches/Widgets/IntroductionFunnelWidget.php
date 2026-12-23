<?php

namespace App\Filament\Resources\MemberMatches\Widgets;

use App\Services\KMatch\IntroductionOutcomes;
use Filament\Widgets\Widget;

/** Le presentazioni tra membri in quattro numeri. */
class IntroductionFunnelWidget extends Widget
{
    protected string $view = 'filament.introduction-funnel';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $outcomes = app(IntroductionOutcomes::class);

        return ['periods' => [
            'Ultimi 90 giorni' => $outcomes->count(now()->subDays(90)),
            'Da sempre'        => $outcomes->count(),
        ]];
    }
}

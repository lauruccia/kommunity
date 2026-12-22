<?php

namespace App\Filament\Resources\MatchComparisons\Pages;

use App\Filament\Resources\MatchComparisons\MatchComparisonResource;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use Filament\Resources\Pages\ListRecords;

class ListMatchComparisons extends ListRecords
{
    protected static string $resource = MatchComparisonResource::class;

    public function getSubheading(): ?string
    {
        $service = app(KMatchService::class);
        if (KMatchScorer::reciprocalMode() !== 'compare') {
            return 'Confronto spento. Per accenderlo: Feature flags › ai_matching › calcolo_reciproco = confronto.';
        }
        if (! $service->needsApproval()) {
            return 'Il confronto ha bisogno del vostro giudizio: accendi anche Feature flags › ai_matching › approvazione_admin = 1.';
        }

        $stats = $service->comparisonStats();
        $line = fn (array $s) => $s['total'] > 0
            ? sprintf('%d%% (%d su %d)', (int) round(100 * $s['good'] / $s['total']), $s['good'], $s['total'])
            : 'ancora nessun giudizio';

        $text = 'Qui trovi le coppie scelte solo dal calcolo reciproco: dite se sono buone, ai membri non arriva nulla. '
            . 'Coppie approvate: calcolo attuale ' . $line($stats['current']) . ', calcolo reciproco ' . $line($stats['reciprocal']) . '.';
        if ($stats['last_run'] && preg_match('/Confronto:.*$/s', $stats['last_run'], $m)) {
            $text .= ' Ultimo giro: ' . mb_substr($m[0], mb_strlen('Confronto: ')) . '.';
        }

        return $text;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Services\Features;
use App\Services\LeaderStats;
use App\Support\PlanetLeaders;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Statistiche del Pianeta per i leader (flag leader_stats).
 * Un leader vede solo i Pianeti che guida; gli admin vedono tutti i Pianeti.
 */
class LeaderStatsController extends Controller
{
    public function index(Request $request, LeaderStats $stats): View
    {
        abort_unless(Features::enabled('leader_stats'), 404);

        $user = $request->user();
        $chapters = PlanetLeaders::isAdmin($user)
            ? Chapter::query()->orderBy('name')->get(['id', 'name'])
            : Chapter::query()->whereIn('id', PlanetLeaders::chapterIds($user))->orderBy('name')->get(['id', 'name']);

        abort_if($chapters->isEmpty(), 403);

        // La pagina segue il Pianeta scelto in alto (Pianeta attivo); ?pianeta=ID per aprirne
        // un altro tra quelli che guidi. Mai un Pianeta che non guidi.
        $requested = (int) $request->query('pianeta');
        $activeId = $user->activePlanetId();
        $chapter = $chapters->firstWhere('id', $requested) ?? $chapters->firstWhere('id', $activeId);

        if (! $chapter) {
            return view('leader-stats.index', [
                'chapters' => $chapters,
                'chapter' => null,
                'activePlanet' => $activeId ? Chapter::find($activeId) : null,
            ]);
        }

        $data = $stats->forChapter($chapter->id);
        $filter = in_array($request->query('vista'), ['ricontattare', 'tutti'], true) ? $request->query('vista') : 'ricontattare';

        return view('leader-stats.index', [
            'chapters' => $chapters,
            'chapter' => $chapter,
            'members' => $filter === 'tutti' ? $data['members'] : $data['members']->where('recontact', true)->values(),
            'kpis' => $data['kpis'],
            'filter' => $filter,
            'quietDays' => $stats->quietDays(),
            'stoppedDays' => $stats->stoppedDays(),
        ]);
    }
}

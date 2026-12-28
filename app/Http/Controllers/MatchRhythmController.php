<?php

namespace App\Http\Controllers;

use App\Services\KMatch\MatchRhythm;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Ne voglio di più" e "Faccio una pausa", dai pulsanti dell'email "Il tuo prossimo match".
 * Il collegamento apre questa pagina: la scelta vale solo dopo la conferma.
 */
class MatchRhythmController extends Controller
{
    private const WEEKS = [1, 2, 4, 8];

    public function edit(Request $request, MatchRhythm $rhythm): View
    {
        abort_unless(MatchRhythm::enabled() && $request->user()->memberProfile, 404);
        $profile = $request->user()->memberProfile;

        return view('kmatch.rhythm', [
            'choice'  => $request->query('scelta') === 'pausa' ? 'pause' : 'more',
            'current' => $rhythm->current($profile),
            'faster'  => $rhythm->faster($profile),
            'paused'  => $profile->match_paused_until?->gte(today()) ? $profile->match_paused_until : null,
            'enabled' => (bool) ($profile->match_enabled ?? true),
            'weeks'   => self::WEEKS,
        ]);
    }

    public function update(Request $request, MatchRhythm $rhythm): RedirectResponse
    {
        abort_unless(MatchRhythm::enabled() && $request->user()->memberProfile, 404);
        $profile = $request->user()->memberProfile;
        $data = $request->validate([
            'action' => ['required', Rule::in(['more', 'pause', 'resume'])],
            'weeks'  => ['exclude_unless:action,pause', 'required', 'integer', Rule::in(self::WEEKS)],
        ]);
        $done = redirect()->route('kmatch.rhythm');

        if ($data['action'] === 'pause') {
            $until = today()->addWeeks((int) $data['weeks']);
            $profile->update(['match_paused_until' => $until->toDateString()]);

            return $done->with('success', __('kmatch_network.pause_saved', ['date' => $until->translatedFormat('j F')]));
        }
        if ($data['action'] === 'resume') {
            $profile->update(['match_paused_until' => null]);

            return $done->with('success', __('kmatch_network.pause_resumed'));
        }
        if (! $step = $rhythm->faster($profile)) {
            return $done->with('error', __('kmatch_rhythm.at_max'));
        }
        // Chi chiede più match non vuole restare in pausa
        $profile->update(['match_frequency' => $step[0], 'match_per_week' => $step[1], 'match_paused_until' => null]);

        return $done->with('success', __('kmatch_rhythm.saved', ['rhythm' => MatchRhythm::label($step)]));
    }
}

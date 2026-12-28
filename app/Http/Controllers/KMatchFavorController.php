<?php

namespace App\Http\Controllers;

use App\Models\KMatchFavor;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Services\Activity;
use App\Services\KMatch\KMatchPresentations;
use App\Services\KMatch\ReturnFavor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Ricambia il favore": chi presentare a chi ti ha fatto lavorare o ti ha fatto conoscere qualcuno. */
class KMatchFavorController extends Controller
{
    /** Quante persone per volta: le altre arrivano dopo aver risposto. */
    private const PER_PAGE = 3;

    public function index(Request $request, ReturnFavor $favors): View
    {
        abort_unless(ReturnFavor::enabled(), 404);
        $me = (int) $request->user()->id;

        return view('kmatch.favors', [
            'favors' => $favors->owed($me)->take(self::PER_PAGE)
                ->map(fn (array $favor) => $favor + ['people' => $favors->suggestions($me, (int) $favor['user']->id)]),
        ]);
    }

    public function store(Request $request, User $user, ReturnFavor $favors, KMatchPresentations $presentations): RedirectResponse
    {
        abort_unless(ReturnFavor::enabled(), 404);
        $me = (int) $request->user()->id;
        $data = $request->validateWithBag('favor' . $user->id, [
            'action'    => ['required', Rule::in(['present', 'team', 'skip'])],
            'person_id' => ['exclude_unless:action,present', 'required', 'integer'],
            'note'      => ['exclude_unless:action,present', 'required', 'string', 'min:10', 'max:300'],
            'request'   => ['exclude_unless:action,team', 'nullable', 'string', 'max:300'],
        ], [
            'person_id.*' => __('kmatch_favor.error_person'),
            'note.*'      => __('kmatch_intro.offer_error_note'),
        ]);
        if (! $favors->owed($me)->contains(fn (array $favor) => (int) $favor['user']->id === (int) $user->id)) {
            return redirect()->route('kmatch.favors')->with('error', __('kmatch_favor.gone'));
        }

        if ($data['action'] === 'present') {
            $person = (int) $data['person_id'];
            if ($problem = $presentations->problem($me, (int) $user->id, $person)) {
                return back()->withInput()->withErrors(['person_id' => __('kmatch_intro.offer_problem_' . $problem)], 'favor' . $user->id);
            }
            $presentations->offer($me, (int) $user->id, $person, trim($data['note']));
            $favors->close($me, (int) $user->id, KMatchFavor::PRESENTED);

            return redirect()->route('kmatch.favors')->with('success', __('kmatch_intro.offer_sent', ['first' => $user->name, 'second' => User::find($person)?->name]));
        }

        $team = $data['action'] === 'team';
        $favors->close($me, (int) $user->id, $team ? KMatchFavor::TEAM : KMatchFavor::SKIPPED, $team ? ($data['request'] ?? null) : null);
        if ($team) {
            Activity::tellAdmins(new ActivityNotification('favor_team', ['member' => $request->user()->name, 'name' => $user->name], url('/admin/favors'), null, '🔄'));
        }

        return redirect()->route('kmatch.favors')->with('success', __('kmatch_favor.' . ($team ? 'team_done' : 'skip_done'), ['name' => $user->name]));
    }
}

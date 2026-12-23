<?php

namespace App\Http\Controllers;

use App\Models\CompanyInterestType;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\Profession;
use App\Models\User;
use App\Services\Features;
use App\Services\KMatch\EventAcquaintances;
use App\Services\KMatch\KMatchHelp;
use App\Services\KMatch\KMatchPresentations;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\MemberNetwork;
use App\Services\KMatch\MissingNeeds;
use App\Services\KMatch\NeedFinder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** K-Match attraverso le persone: "Vi presento", "Chi posso presentare", "La tua rete", "Di cosa hai bisogno?". */
class KMatchNetworkController extends Controller
{
    /** Persone mostrate per ogni cerchio della rete. */
    private const PER_CIRCLE = 60;

    /** Persone disegnate su ogni cerchio. */
    private const MAP_DOTS = 40;

    /** Voci di "per professione" e "attraverso chi". */
    private const TOP = 6;

    /** Scelte massime per ognuno dei due elenchi di "Chi posso presentare". */
    private const MAX_CHOICES = 15;

    private const SUGGESTED = 12;

    /** "Vi presento": propone a due persone di conoscersi. */
    public function offer(Request $request, KMatchPresentations $presentations): RedirectResponse
    {
        abort_unless(KMatchPresentations::enabled(), 404);
        $data = $request->validate([
            'first_id'  => ['required', 'integer'],
            'second_id' => ['required', 'integer'],
            'note'      => ['required', 'string', 'min:10', 'max:300'],
        ], [
            'first_id.*'  => __('kmatch_intro.offer_error_people'),
            'second_id.*' => __('kmatch_intro.offer_error_people'),
            'note.*'      => __('kmatch_intro.offer_error_note'),
        ]);
        $me = (int) $request->user()->id;
        [$a, $b] = [(int) $data['first_id'], (int) $data['second_id']];

        if ($problem = $presentations->problem($me, $a, $b)) {
            return back()->withInput()->withErrors(['second_id' => __('kmatch_intro.offer_problem_' . $problem)]);
        }
        $intro = $presentations->offer($me, $a, $b, trim($data['note']));

        return back()->with('success', __('kmatch_intro.offer_sent', ['first' => $intro->requester?->name, 'second' => $intro->target?->name]));
    }

    /** Risposta di una delle due persone presentate. */
    public function answer(Request $request, MemberIntroduction $memberIntroduction, KMatchPresentations $presentations): RedirectResponse
    {
        abort_unless(KMatchService::enabled(), 404);
        $me = (int) $request->user()->id;
        abort_unless(in_array($me, [(int) $memberIntroduction->requester_id, (int) $memberIntroduction->target_id], true), 403);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline'])]]);

        if (! MemberIntroduction::query()->waitingFor($me)->whereKey($memberIntroduction->id)->exists()) {
            return redirect()->route('kmatch.introductions')->with('error', __('kmatch_intro.offer_gone'));
        }

        $match = $presentations->answer($memberIntroduction, $me, $data['action'] === 'accept');
        if ($match) {
            return redirect()->route('kmatch.show', $match)->with('success', __('kmatch_intro.offer_match'));
        }

        return redirect()->route('kmatch.introductions')->with('success', $data['action'] === 'accept'
            ? __('kmatch_intro.offer_accepted', ['name' => $memberIntroduction->otherFor($me)?->name])
            : __('kmatch_intro.offer_declined'));
    }

    /** "La tua rete": chi conosci, chi ti possono presentare, chi è a due passaggi. */
    public function network(Request $request, MemberNetwork $network, EventAcquaintances $acquaintances): View
    {
        abort_unless(KMatchService::enabled() && Features::enabled(MemberNetwork::FLAG), 404);
        $me = (int) $request->user()->id;
        $filters = $request->validate([
            'nome'        => ['nullable', 'string', 'max:80'],
            'professione' => ['nullable', 'integer'],
            'zona'        => ['nullable', 'integer'],
            'tramite'     => ['nullable', 'integer'],
        ]);
        $circles = $network->circles($me);
        $people = $network->people(array_keys($circles['first'] + $circles['second'] + $circles['third']));

        $regionOf = fn (User $u) => $u->memberProfile?->city?->region ?? $u->memberProfile?->region;
        $words = preg_split('/\s+/', mb_strtolower(trim($filters['nome'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $keep = function (int $id) use ($people, $filters, $words, $regionOf): bool {
            if (! $person = $people->get($id)) {
                return false;
            }
            $professions = $person->memberProfile?->professions ?? collect();
            $text = mb_strtolower($person->name . ' ' . $professions->pluck('name')->join(' '));

            return (empty($filters['professione']) || $professions->contains('id', (int) $filters['professione']))
                && (empty($filters['zona']) || (int) $regionOf($person)?->id === (int) $filters['zona'])
                && collect($words)->every(fn (string $w) => str_contains($text, $w));
        };
        $shown = array_map(fn (array $circle) => array_filter($circle, $keep, ARRAY_FILTER_USE_KEY), $circles);
        if ($via = (int) ($filters['tramite'] ?? 0)) {
            $shown['first'] = array_intersect_key($shown['first'], [$via => true]);
            $shown['second'] = array_filter($shown['second'], fn (array $friends) => in_array($via, $friends, true));
            $shown['third'] = array_filter($shown['third'], fn (array $path) => $path[0] === $via);
        }

        // Per professione e "attraverso chi": sempre sul gruppo "Ti possono presentare" intero
        $second = $people->only(array_keys($circles['second']));
        $friends = array_count_values(array_merge([], ...array_values($circles['second'])));
        arsort($friends);

        return view('kmatch.network', [
            'circles'     => array_map(fn (array $circle) => array_slice($circle, 0, self::PER_CIRCLE, true), $shown),
            'totals'      => array_map('count', $circles),
            'counts'      => array_map('count', $shown),
            'map'         => array_map(fn (array $circle) => array_slice(array_keys($circle), 0, self::MAP_DOTS), $circles),
            'people'      => $people,
            'filters'     => array_filter($filters),
            'via'         => $people->get($via),
            'professions' => $people->flatMap(fn (User $u) => $u->memberProfile?->professions ?? [])->unique('id')->sortBy('name'),
            'regions'     => $people->map($regionOf)->filter()->unique('id')->sortBy('name'),
            'byProfession' => $second->flatMap(fn (User $u) => ($u->memberProfile?->professions ?? collect())->take(1))
                ->groupBy('id')->map(fn ($same) => ['name' => $same->first()->name, 'n' => $same->count()])->sortByDesc('n')->take(self::TOP),
            'byFriend'    => array_slice($friends, 0, self::TOP, true),
            'isBridge'    => $network->isBridge($me),
            'events'      => EventAcquaintances::enabled() ? $acquaintances->recentFor($me) : collect(),
            'matches'     => MemberMatch::query()->where('user_id', $me)->pluck('id', 'matched_user_id'),
            'requested'   => MemberIntroduction::query()->where('requester_id', $me)->where('status', MemberIntroduction::PENDING)->pluck('target_id')->flip(),
        ]);
    }

    /** "Chi posso presentare": scelta rapida di professioni e tipi di cliente. */
    public function editIntroductions(Request $request): View
    {
        abort_unless(KMatchService::enabled() && Features::enabled(KMatchScorer::INTRO_FLAG), 404);
        $profile = $request->user()->memberProfile()->with(['introProfessions:id', 'introClientTypes:id'])->firstOrFail();

        // Chi ha selezionato quasi tutte le professioni non ne cerca una in particolare
        $threshold = Profession::openToAllThreshold(Profession::query()->active()->count()) ?? PHP_INT_MAX;
        $openToAll = DB::table('member_profile_profession_interest')->groupBy('member_profile_id')
            ->havingRaw('COUNT(*) >= ?', [$threshold])->pluck('member_profile_id');
        $soughtProfessions = DB::table('member_profile_profession_interest')
            ->whereNotIn('member_profile_id', $openToAll)->where('member_profile_id', '!=', $profile->id)
            ->groupBy('profession_id')->selectRaw('profession_id, COUNT(*) as n')->pluck('n', 'profession_id');
        $soughtClients = DB::table('company_interest_type_member_profile')->where('member_profile_id', '!=', $profile->id)
            ->groupBy('company_interest_type_id')->selectRaw('company_interest_type_id, COUNT(*) as n')->pluck('n', 'company_interest_type_id');

        $options = fn ($rows, $sought) => $rows
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'sought' => (int) ($sought[$row->id] ?? 0)])
            ->sortBy([['sought', 'desc'], ['name', 'asc']])->values();

        return view('kmatch.can_introduce', [
            'lists' => [
                'clients' => [
                    'options'  => $options(CompanyInterestType::query()->where('is_active', true)->get(['id', 'name']), $soughtClients),
                    'selected' => $profile->introClientTypes->pluck('id')->all(),
                ],
                'professions' => [
                    'options'  => $options(Profession::query()->active()->get(['id', 'name']), $soughtProfessions),
                    'selected' => $profile->introProfessions->pluck('id')->all(),
                ],
            ],
            'suggested' => self::SUGGESTED,
            'max'       => self::MAX_CHOICES,
        ]);
    }

    public function updateIntroductions(Request $request): RedirectResponse
    {
        abort_unless(KMatchService::enabled() && Features::enabled(KMatchScorer::INTRO_FLAG), 404);
        $profile = $request->user()->memberProfile()->firstOrFail();
        $data = $request->validate([
            'professions'   => ['nullable', 'array', 'max:' . self::MAX_CHOICES],
            'professions.*' => ['integer', 'distinct', 'exists:professions,id'],
            'clients'       => ['nullable', 'array', 'max:' . self::MAX_CHOICES],
            'clients.*'     => ['integer', 'distinct', 'exists:company_interest_types,id'],
        ], [
            'professions.max' => __('kmatch_network.intro_too_many', ['max' => self::MAX_CHOICES]),
            'clients.max'     => __('kmatch_network.intro_too_many', ['max' => self::MAX_CHOICES]),
        ]);

        DB::transaction(function () use ($profile, $data): void {
            $profile->introProfessions()->sync($data['professions'] ?? []);
            $profile->introClientTypes()->sync($data['clients'] ?? []);
        });

        return redirect()->route('kmatch.index')->with('success', __('kmatch_network.intro_saved'));
    }

    /** "Di cosa hai bisogno?": la frase resta in sessione, non nell'indirizzo della pagina. */
    public function search(Request $request): RedirectResponse
    {
        abort_unless(NeedFinder::enabled(), 404);
        $data = $request->validate([
            'need' => ['required', 'string', 'min:4', 'max:200'],
            'mode' => ['nullable', Rule::in(['solve', 'introduce'])],
            'zone' => ['nullable', Rule::in(['all', 'region', 'province'])],
        ], ['need.*' => __('kmatch_network.need_error')]);
        $request->session()->put('kmatch.need', [
            'need' => trim($data['need']), 'mode' => $data['mode'] ?? 'solve', 'zone' => $data['zone'] ?? 'all',
        ]);
        // Una ricerca conta una volta, anche se poi si ricarica la pagina
        $request->session()->flash('kmatch.need_new', true);

        return redirect()->route('kmatch.need');
    }

    public function need(Request $request, NeedFinder $finder, MemberNetwork $network, MissingNeeds $missing, KMatchHelp $help): View
    {
        abort_unless(NeedFinder::enabled(), 404);
        $me = (int) $request->user()->id;
        ['need' => $need, 'mode' => $mode, 'zone' => $zone] = $request->session()->get('kmatch.need', ['need' => '', 'mode' => 'solve', 'zone' => 'all']);
        $results = $need === '' ? [] : ($mode === 'introduce' ? $finder->findIntroducers($me, $need, $zone) : $finder->find($me, $need, $zone));

        $reported = $need !== '' && $results === [] && MissingNeeds::enabled();
        if ($reported && $request->session()->get('kmatch.need_new')) {
            $missing->record($request->user(), $need, $mode, $zone);
        }
        $helpOn = $need !== '' && KMatchHelp::enabled();

        return view('kmatch.need', [
            'reported'    => $reported,
            'helpRequest' => $helpOn ? $help->openRequest($me, $need) : null,
            'helpers'     => $helpOn && $results ? count($help->recipients($me, $need, $mode, $zone)) : 0,
            'need'    => $need,
            'mode'    => $mode,
            'zone'    => $zone,
            'results' => $results,
            'people'  => $network->people(array_filter([...array_column($results, 'user_id'), ...array_column($results, 'target_id')])),
            'board'   => Features::enabled('opportunity_board') && $request->user()->memberProfile?->active_chapter_id,
        ]);
    }
}

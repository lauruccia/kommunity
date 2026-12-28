<?php

namespace App\Http\Controllers;

use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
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
use App\Services\KMatch\NetworkMap;
use App\Services\KMatch\PickerOptions;
use App\Services\PersonCards;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** K-Match attraverso le persone: "Vi presento", "Chi posso presentare", "La tua rete", "Di cosa hai bisogno?". */
class KMatchNetworkController extends Controller
{
    /** Righe dell'elenco della rete, e quante se ne aggiungono con "Mostra altri". */
    private const PER_PAGE = 20;

    /** Livelli della rete, come nell'indirizzo della pagina (?livello=2). */
    private const LEVELS = [1 => 'first', 2 => 'second', 3 => 'third'];

    /** Motivi di affinità che bastano per consigliare una persona da farsi presentare. */
    private const WHAT_I_SEEK = ['weekly_goal', 'you_seek', 'you_seek_near', 'goals', 'can_introduce'];
    private const USEFUL = ['seeks_you', 'seeks_near', 'complementary', 'seeks_offer', 'you_introduce', 'shared_clients'];

    /** Consigliati e voci di "per professione" e "chi può presentarti altre persone". */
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

    /** "La tua rete": chi conosci, chi ti possono presentare, chi è a due passaggi. Un livello alla volta. */
    public function network(Request $request, MemberNetwork $network, EventAcquaintances $acquaintances, PersonCards $cards): View
    {
        abort_unless(KMatchService::enabled() && Features::enabled(MemberNetwork::FLAG), 404);
        $me = (int) $request->user()->id;
        $filters = $request->validate([
            'nome'        => ['nullable', 'string', 'max:80'],
            'professione' => ['nullable', 'integer'],
            'zona'        => ['nullable', 'integer'],
            'tramite'     => ['nullable', 'integer'],
            'livello'     => ['nullable', 'integer', Rule::in(array_keys(self::LEVELS))],
            'mostra'      => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);
        $level = self::LEVELS[(int) ($filters['livello'] ?? 0)] ?? null;
        $limit = max(self::PER_PAGE, (int) ($filters['mostra'] ?? 0));
        $filters = array_filter(array_diff_key($filters, ['livello' => 1, 'mostra' => 1]));

        $circles = $network->circles($me);
        $people = $network->people(array_keys($circles['first'] + $circles['second'] + $circles['third']));
        $circles = array_map(fn (array $circle) => array_filter($circle, fn (int $id) => $people->has($id), ARRAY_FILTER_USE_KEY), $circles);

        // "Ti possono presentare" dalle persone più affini, gli altri due livelli in ordine alfabetico
        $affinity = $cards->reasons($me, array_keys($circles['second']));
        uksort($circles['second'], fn (int $a, int $b) => [$affinity[$b]['score'] ?? 0, $a] <=> [$affinity[$a]['score'] ?? 0, $b]);
        foreach (['first', 'third'] as $circle) {
            uksort($circles[$circle], fn (int $a, int $b) => strcasecmp($people[$a]->name, $people[$b]->name) ?: $a <=> $b);
        }

        // Chi conosci => persone che può presentarti
        $opens = [];
        foreach ($circles['second'] as $id => $friends) {
            foreach ($friends as $friend) {
                $opens[$friend][] = $id;
            }
        }
        uasort($opens, fn (array $x, array $y) => count($y) <=> count($x));

        $regionOf = fn (User $u) => $u->memberProfile?->city?->region ?? $u->memberProfile?->region;
        $shown = $this->filterCircles($circles, $filters, $people, $regionOf);
        $counts = array_map('count', $shown);

        // Senza scelta, o se con i filtri il livello resta vuoto, si apre il primo con qualcuno
        if (! $level || ($filters && $counts[$level] === 0)) {
            $level = collect(['second', 'first', 'third'])->first(fn (string $l) => $counts[$l] > 0) ?? $level ?? 'first';
        }

        $matches = MemberMatch::query()->where('user_id', $me)->pluck('id', 'matched_user_id');
        $requested = MemberIntroduction::query()->where('requester_id', $me)->where('status', MemberIntroduction::PENDING)->pluck('target_id')->flip();
        $suggested = $filters || $level !== 'second' ? [] : $this->suggested($shown['second'], $affinity, $matches, $requested);
        $list = array_diff_key($shown[$level], $suggested);

        $second = $people->only(array_keys($circles['second']));

        return view('kmatch.network', [
            'level'       => $level,
            'levels'      => array_flip(self::LEVELS),
            'suggested'   => $suggested,
            'rows'        => array_slice($list, 0, $limit, true),
            'left'        => max(0, count($list) - $limit),
            'next'        => $limit + self::PER_PAGE,
            'perPage'     => self::PER_PAGE,
            'totals'      => array_map('count', $circles),
            'counts'      => $counts,
            'map'         => NetworkMap::build(array_keys($circles['first']), $opens, $people),
            'people'      => $people,
            'filters'     => $filters,
            'opens'       => array_map('count', $opens),
            'professions' => $people->flatMap(fn (User $u) => $u->memberProfile?->professions ?? [])->unique('id')->sortBy('name'),
            'regions'     => $people->map($regionOf)->filter()->unique('id')->sortBy('name'),
            'byProfession' => $second->flatMap(fn (User $u) => ($u->memberProfile?->professions ?? collect())->take(1))
                ->groupBy('id')->map(fn ($same) => ['name' => $same->first()->name, 'n' => $same->count()])->sortByDesc('n')->take(self::TOP),
            'byFriend'    => array_slice(array_map('count', $opens), 0, self::TOP, true),
            'isBridge'    => $network->isBridge($me),
            'events'      => EventAcquaintances::enabled() ? $acquaintances->recentFor($me) : collect(),
            'matches'     => $matches,
            'requested'   => $requested,
        ]);
    }

    /** I filtri valgono per tutti e tre i livelli. */
    private function filterCircles(array $circles, array $filters, Collection $people, \Closure $regionOf): array
    {
        $words = preg_split('/\s+/', mb_strtolower(trim($filters['nome'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $keep = function (int $id) use ($people, $filters, $words, $regionOf): bool {
            $person = $people[$id];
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

        return $shown;
    }

    /**
     * Le persone da farsi presentare per prime: prima chi risponde a quello che cerchi, poi chi cerca
     * te o lavora con gli stessi clienti. Fuori chi è già un tuo match o ha già una richiesta in corso.
     *
     * @return array<int,array{friends:array<int,int>, reason:array}>
     */
    private function suggested(array $second, array $affinity, Collection $matches, Collection $requested): array
    {
        $picked = ['mine' => [], 'other' => []];
        foreach ($second as $id => $friends) {
            $reason = $affinity[$id]['reason'] ?? null;
            if (! $reason || $matches->has($id) || $requested->has($id)) {
                continue;
            }
            $group = in_array($reason['key'], self::WHAT_I_SEEK, true) ? 'mine' : (in_array($reason['key'], self::USEFUL, true) ? 'other' : null);
            if ($group) {
                $picked[$group][$id] = ['friends' => $friends, 'reason' => $reason];
            }
        }

        return array_slice($picked['mine'] + $picked['other'], 0, self::TOP, true);
    }

    /** "Chi posso presentare": scelta rapida di professioni e tipi di cliente. */
    public function editIntroductions(Request $request): View
    {
        abort_unless(KMatchService::enabled() && Features::enabled(KMatchScorer::INTRO_FLAG), 404);
        $profile = $request->user()->memberProfile()->with(['introProfessions:id', 'introClientTypes:id'])->firstOrFail();

        return view('kmatch.can_introduce', [
            'lists' => [
                'clients' => [
                    'options'  => PickerOptions::clients($profile->id),
                    'selected' => $profile->introClientTypes->pluck('id')->all(),
                ],
                'professions' => [
                    'options'  => PickerOptions::professions($profile->id),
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
            'zone' => ['nullable', Rule::in(['all', 'region', 'province'])],
        ], ['need.*' => __('kmatch_network.need_error')]);
        $request->session()->put('kmatch.need', [
            'need' => trim($data['need']), 'zone' => $data['zone'] ?? 'all',
        ]);
        // Una ricerca conta una volta, anche se poi si ricarica la pagina
        $request->session()->flash('kmatch.need_new', true);

        return redirect()->route('kmatch.need');
    }

    public function need(Request $request, NeedFinder $finder, MemberNetwork $network, MissingNeeds $missing, KMatchHelp $help): View
    {
        abort_unless(NeedFinder::enabled(), 404);
        $me = (int) $request->user()->id;
        ['need' => $need, 'zone' => $zone] = $request->session()->get('kmatch.need', ['need' => '', 'zone' => 'all']);
        $results = $need === '' ? [] : $finder->find($me, $need, $zone);

        $reported = $need !== '' && $results === [] && MissingNeeds::enabled();
        if ($reported && $request->session()->get('kmatch.need_new')) {
            $missing->record($request->user(), $need, $zone);
        }
        $helpOn = $need !== '' && KMatchHelp::enabled();

        return view('kmatch.need', [
            'reported'    => $reported,
            'helpRequest' => $helpOn ? $help->openRequest($me, $need) : null,
            'helpers'     => $helpOn && $results ? count($help->recipients($me, $need, $zone)) : 0,
            'need'    => $need,
            'zone'    => $zone,
            'results' => $results,
            'people'  => $network->people(array_column($results, 'user_id')),
            'board'   => Features::enabled('opportunity_board') && $request->user()->memberProfile?->active_chapter_id,
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\KMatchHelpReply;
use App\Models\KMatchHelpRequest;
use App\Models\MemberMatch;
use App\Services\KMatch\EventAcquaintances;
use App\Services\KMatch\KMatchHelp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Puoi aiutare qualcuno?" e "Ci siamo conosciuti" agli eventi. */
class KMatchHelpController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(KMatchHelp::enabled(), 404);
        $me = (int) $request->user()->id;
        $person = ['memberProfile.professions', 'memberProfile.city', 'memberProfile.region', 'memberOnepage'];
        $mine = KMatchHelpRequest::query()->where('user_id', $me)->withCount('replies')
            ->with(['replies' => fn ($q) => $q->where('offered', true)->oldest('answered_at')->with(['user' => fn ($q) => $q->with($person)])])
            ->latest()->limit(10)->get();

        return view('kmatch.help', [
            'asked' => KMatchHelpReply::query()->waitingFor($me)->with(['request.user' => fn ($q) => $q->with($person)])->oldest()->get(),
            'mine'  => $mine,
            'matches' => MemberMatch::query()->where('user_id', $me)
                ->whereIn('matched_user_id', $mine->flatMap->replies->pluck('user_id'))->pluck('id', 'matched_user_id'),
        ]);
    }

    /** Manda alle persone adatte l'ultima ricerca fatta, solo con la conferma di chi cerca. */
    public function store(Request $request, KMatchHelp $help): RedirectResponse
    {
        abort_unless(KMatchHelp::enabled(), 404);
        $request->validate(['consent' => ['accepted']], ['consent.*' => __('kmatch_help.error_consent')]);
        $search = $request->session()->get('kmatch.need');
        if (! $search) {
            return redirect()->route('kmatch.index');
        }
        $me = $request->user();
        if ($help->openRequest((int) $me->id, $search['need'])) {
            return redirect()->route('kmatch.help');
        }
        if (! $help->canAsk((int) $me->id)) {
            return back()->with('error', __('kmatch_help.error_too_many'));
        }
        $recipients = $help->recipients((int) $me->id, $search['need'], $search['mode'], $search['zone']);
        if ($recipients === []) {
            return back()->with('error', __('kmatch_help.error_nobody'));
        }
        $help->ask($me, $search['need'], $search['mode'], $recipients);

        return redirect()->route('kmatch.help')->with('success', trans_choice('kmatch_help.sent', count($recipients), ['n' => count($recipients)]));
    }

    public function answer(Request $request, KMatchHelpReply $reply, KMatchHelp $help): RedirectResponse
    {
        abort_unless(KMatchHelp::enabled(), 404);
        $me = (int) $request->user()->id;
        abort_unless((int) $reply->user_id === $me, 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['offer', 'pass'])],
            'note'   => ['nullable', 'string', 'max:300'],
        ]);
        if (! KMatchHelpReply::query()->waitingFor($me)->whereKey($reply->id)->exists()) {
            return redirect()->route('kmatch.help')->with('error', __('kmatch_help.gone'));
        }
        $offered = $data['action'] === 'offer';
        $help->answer($reply, $offered, filled($data['note'] ?? null) ? trim($data['note']) : null);

        return redirect()->route('kmatch.help')->with('success', $offered
            ? __('kmatch_help.offered', ['name' => $reply->request->user?->name])
            : __('kmatch_help.passed'));
    }

    public function close(Request $request, KMatchHelpRequest $helpRequest): RedirectResponse
    {
        abort_unless(KMatchHelp::enabled(), 404);
        abort_unless((int) $helpRequest->user_id === (int) $request->user()->id, 403);
        $helpRequest->update(['closed_at' => $helpRequest->closed_at ?? now()]);

        return redirect()->route('kmatch.help')->with('success', __('kmatch_help.closed_done'));
    }

    /** "Ci siamo conosciuti a questo evento": vale quando lo dicono entrambi. */
    public function eventMet(Request $request, Event $event, EventAcquaintances $acquaintances): RedirectResponse
    {
        abort_unless(EventAcquaintances::enabled(), 404);
        $data = $request->validate(['other_id' => ['required', 'integer'], 'met' => ['required', 'boolean']]);
        $me = (int) $request->user()->id;
        $row = $acquaintances->list($event, $me)->first(fn (array $row) => (int) $row['user']->id === (int) $data['other_id']);
        abort_unless($row, 422);

        $confirmed = $acquaintances->answer($event, $me, (int) $row['user']->id, (bool) $data['met']);
        $message = match (true) {
            $confirmed           => 'done_confirmed',
            (bool) $data['met']  => 'done_waiting',
            default              => 'done_no',
        };

        return redirect()->to(route('events.show', $event) . '#conosciuti')->with('success', __('kmatch_events.' . $message, ['name' => $row['user']->name]));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\GiftInvite;
use App\Services\KMatch\GiftMeetings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Regala un incontro": invito a una persona non iscritta, con il nome di un membro se è d'accordo. */
class GiftMeetingController extends Controller
{
    /** Email, indirizzi web e numeri di telefono: dei non iscritti il sito tiene solo nome e lavoro. */
    private const NO_CONTACTS = 'not_regex:/\S+@\S+|https?:|\+?\d(?:[\s.\/-]?\d){6,}/iu';

    public function index(Request $request, GiftMeetings $gifts): View
    {
        abort_unless(GiftMeetings::enabled(), 404);
        $me = (int) $request->user()->id;

        return view('kmatch.gift_meetings', [
            'asked'   => GiftInvite::query()->waitingFor($me)->with('user.memberProfile')->oldest()->get(),
            'mine'    => GiftInvite::query()->where('user_id', $me)->with(['user', 'member.memberProfile.professions', 'guest'])->latest()->limit(20)->get(),
            'members' => $gifts->members($me),
            'gifts'   => $gifts,
        ]);
    }

    public function store(Request $request, GiftMeetings $gifts): RedirectResponse
    {
        abort_unless(GiftMeetings::enabled(), 404);
        $data = $request->validate([
            'member_id'  => ['required', 'integer'],
            'guest_name' => ['required', 'string', 'max:40', self::NO_CONTACTS],
            'guest_job'  => ['required', 'string', 'max:100', self::NO_CONTACTS],
            'reason'     => ['required', 'string', 'min:10', 'max:300', self::NO_CONTACTS],
        ], [
            'member_id.*'    => __('gift_meeting.error_member'),
            '*.not_regex'    => __('gift_meeting.error_contacts'),
            'guest_name.*'   => __('gift_meeting.error_guest'),
            'guest_job.*'    => __('gift_meeting.error_job'),
            'reason.*'       => __('gift_meeting.error_reason'),
        ]);
        $me = $request->user();
        if ($problem = $gifts->problem((int) $me->id, (int) $data['member_id'])) {
            return back()->withInput()->withErrors(['member_id' => __('gift_meeting.problem_' . $problem)]);
        }
        $invite = $gifts->ask($me, (int) $data['member_id'], trim($data['guest_name']), trim($data['guest_job']), trim($data['reason']));

        return redirect()->route('gift-meetings.index')->with('success', __('gift_meeting.sent', ['name' => $invite->member?->name]));
    }

    public function answer(Request $request, GiftInvite $giftInvite, GiftMeetings $gifts): RedirectResponse
    {
        abort_unless(GiftMeetings::enabled(), 404);
        $me = (int) $request->user()->id;
        abort_unless((int) $giftInvite->member_id === $me, 403);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline'])]]);
        if (! GiftInvite::query()->waitingFor($me)->whereKey($giftInvite->id)->exists()) {
            return redirect()->route('gift-meetings.index')->with('error', __('gift_meeting.gone'));
        }
        $accept = $data['action'] === 'accept';
        $gifts->answer($giftInvite, $accept);

        return redirect()->route('gift-meetings.index')->with('success', __('gift_meeting.' . ($accept ? 'accepted_done' : 'declined_done')));
    }

    public function destroy(Request $request, GiftInvite $giftInvite): RedirectResponse
    {
        abort_unless(GiftMeetings::enabled(), 404);
        abort_unless((int) $giftInvite->user_id === (int) $request->user()->id, 403);
        $giftInvite->delete();

        return redirect()->route('gift-meetings.index')->with('success', __('gift_meeting.deleted'));
    }
}

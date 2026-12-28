<?php

namespace App\Http\Controllers;

use App\Models\GiftInvite;
use App\Services\KMatch\GiftGuests;
use App\Services\KMatch\GiftMeetings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Regala un incontro": un membro invita una persona non iscritta a conoscere un suo contatto. */
class GiftMeetingController extends Controller
{
    /** Email, telefoni e indirizzi web: questi testi finiscono in un'email mandata dal sito. */
    private const NO_CONTACTS = 'not_regex:/\S+@\S+|https?:|www\.|\]\(|<[a-z\/!]|\b[\w-]+\.(?:com|it|net|org|info|eu|io|biz|co)\b|\+?\d(?:[\s.\/-]?\d){6,}/iu';

    public function index(Request $request, GiftMeetings $gifts, GiftGuests $guests): View
    {
        abort_unless(GiftMeetings::enabled(), 404);
        $me = (int) $request->user()->id;

        return view('kmatch.gift_meetings', [
            'asked'   => GiftInvite::query()->waitingFor($me)->with('user.memberProfile')->oldest()->get(),
            'guests'  => $guests->forMember($me),
            'mine'    => $gifts->listFor($me),
            'members' => $gifts->members($me),
            'gifts'   => $gifts,
            'days'    => GiftMeetings::days(),
        ]);
    }

    public function store(Request $request, GiftMeetings $gifts): RedirectResponse
    {
        abort_unless(GiftMeetings::enabled(), 404);
        $request->merge(['guest_email' => mb_strtolower(trim((string) $request->input('guest_email')))]);
        $data = $request->validate([
            'member_id'   => ['required', 'integer'],
            'guest_name'  => ['required', 'string', 'max:40', self::NO_CONTACTS],
            'guest_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'guest_job'   => ['required', 'string', 'max:100', self::NO_CONTACTS],
            'reason'      => ['required', 'string', 'min:10', 'max:300', self::NO_CONTACTS],
            'agreed'      => ['accepted'],
        ], [
            'member_id.*'    => __('gift_meeting.error_member'),
            '*.not_regex'    => __('gift_meeting.error_contacts'),
            'guest_name.*'   => __('gift_meeting.error_guest'),
            'guest_email.*'  => __('gift_meeting.error_email'),
            'guest_job.*'    => __('gift_meeting.error_job'),
            'reason.*'       => __('gift_meeting.error_reason'),
            'agreed.*'       => __('gift_meeting.error_agreed'),
        ]);
        $me = $request->user();
        $memberId = (int) $data['member_id'];
        if ($problem = $gifts->problem((int) $me->id, $memberId)) {
            return back()->withInput()->withErrors(['member_id' => __('gift_meeting.problem_' . $problem)]);
        }
        if (mb_strtolower($me->email) === $data['guest_email']) {
            return back()->withInput()->withErrors(['guest_email' => __('gift_meeting.problem_own')]);
        }
        if (! $gifts->canWriteTo($data['guest_email'])) {
            return back()->withInput()->withErrors(['guest_email' => __('gift_meeting.problem_address')]);
        }
        $invite = $gifts->ask($me, $memberId, [
            'guest_name' => trim($data['guest_name']), 'guest_email' => $data['guest_email'],
            'guest_job' => trim($data['guest_job']), 'reason' => trim($data['reason']),
        ], app()->getLocale());

        return redirect()->route('gift-meetings.index')->with('success', __('gift_meeting.sent', ['name' => $invite->member?->name, 'guest' => $invite->guest_name]));
    }

    public function answer(Request $request, GiftInvite $giftInvite, GiftMeetings $gifts): RedirectResponse
    {
        abort_unless(GiftMeetings::enabled(), 404);
        $me = (int) $request->user()->id;
        abort_unless((int) $giftInvite->member_id === $me, 403);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'decline'])]]);
        if (! GiftInvite::query()->waitingFor($me)->whereKey($giftInvite->id)->exists()) {
            return $this->back('gone', 'error');
        }
        $accept = $data['action'] === 'accept';
        if (! $gifts->answer($giftInvite, $accept)) {
            return $this->back('mail_failed', 'error');
        }

        return $this->back($accept ? 'accepted_done' : 'declined_done');
    }

    /** Il membro gestisce l'incontro con la persona invitata. */
    public function meeting(Request $request, GiftInvite $giftInvite, GiftGuests $guests): RedirectResponse
    {
        abort_unless(GiftMeetings::enabled(), 404);
        abort_unless((int) $giftInvite->member_id === (int) $request->user()->id, 403);
        $data = $request->validate(['action' => ['required', Rule::in(['choose', 'other_times', 'cancel', 'withdraw'])], 'time' => ['nullable', 'string', 'max:20']]);
        $action = $data['action'];
        $possible = GiftGuests::usable($giftInvite) && match ($action) {
            'choose'      => ! $giftInvite->meeting_at,
            'other_times' => (bool) $giftInvite->proposals,
            'cancel'      => $giftInvite->hasUpcomingMeeting(),
            'withdraw'    => true,
        };
        if (! $possible) {
            return $this->back('gone', 'error');
        }
        if ($action === 'choose' && ! $guests->acceptProposal($giftInvite, (string) ($data['time'] ?? ''))) {
            return $this->back('choose_failed', 'error');
        }
        match ($action) {
            'choose'      => null,
            'other_times' => $guests->refuseProposals($giftInvite),
            'cancel'      => $guests->cancelByMember($giftInvite),
            'withdraw'    => $guests->withdrawByMember($giftInvite),
        };

        return $this->back($action . '_done');
    }

    /** Chi invita ritira l'invito, finché l'incontro non è fissato. Una riga già conclusa sparisce dall'elenco. */
    public function destroy(Request $request, GiftInvite $giftInvite, GiftGuests $guests): RedirectResponse
    {
        abort_unless(GiftMeetings::enabled(), 404);
        abort_unless((int) $giftInvite->user_id === (int) $request->user()->id, 403);
        if ($giftInvite->isOldVersion() || $giftInvite->joined_at) {
            $giftInvite->delete();

            return $this->back('deleted');
        }
        if (! GiftGuests::canWithdraw($giftInvite)) {
            return $this->back('not_withdrawn', 'error');
        }
        $guests->withdrawByInviter($giftInvite);

        return $this->back('deleted');
    }

    private function back(string $message, string $type = 'success'): RedirectResponse
    {
        return redirect()->route('gift-meetings.index')->with($type, __('gift_meeting.' . $message));
    }
}

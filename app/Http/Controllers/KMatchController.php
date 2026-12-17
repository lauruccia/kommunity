<?php

namespace App\Http\Controllers;

use App\Models\AvailabilitySlot;
use App\Models\MemberMatch;
use App\Services\KMatch\KMatchProfileCoach;
use App\Services\KMatch\KMatchReliability;
use App\Services\KMatch\KMatchService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KMatchController extends Controller
{
    public function __construct(private readonly KMatchService $kmatch) {}

    public function index(Request $request): View
    {
        $matches = MemberMatch::query()
            ->where('user_id', $request->user()->id)
            ->with(['matchedUser.memberProfile.professions', 'matchedUser.memberProfile.city', 'oneToOneRequest'])
            ->latest()
            ->get();

        return view('kmatch.index', [
            'open'    => $matches->filter(fn (MemberMatch $m) => $m->isOpen()),
            'past'    => $matches->reject(fn (MemberMatch $m) => $m->isOpen()),
            'enabled' => KMatchService::enabled(),
        ]);
    }

    /** Guida "Come ottenere il massimo da K-Match" con controllo del profilo. */
    public function guide(Request $request, KMatchProfileCoach $coach, KMatchReliability $reliability): View
    {
        $user = $request->user();
        $profile = $user->memberProfile;

        return view('kmatch.guide', [
            'enabled'     => KMatchService::enabled(),
            'profile'     => $profile,
            'check'       => $profile ? $coach->checklist($profile) : null,
            'review'      => $profile ? $coach->cachedReview($profile) : null,
            'aiAvailable' => $coach->aiConfigured(),
            'reliability' => $reliability->forUser($user->id),
        ]);
    }

    /** Chiede all'AI consigli sul profilo (risultato in cache per 24 ore). */
    public function coach(Request $request, KMatchProfileCoach $coach): RedirectResponse
    {
        $profile = $request->user()->memberProfile;
        abort_unless($profile && $coach->aiConfigured(), 422);

        $review = $coach->aiReview($profile, app()->getLocale());

        return redirect()->to(route('kmatch.guide') . '#ai')
            ->with($review ? 'success' : 'error', __($review ? 'kmatch_guide.ai_done' : 'kmatch_guide.ai_failed'));
    }

    public function show(Request $request, MemberMatch $memberMatch): View
    {
        $this->authorizeMatch($request, $memberMatch);
        $this->kmatch->markSeen($memberMatch);

        $memberMatch->load([
            'matchedUser.memberProfile.professions',
            'matchedUser.memberProfile.city',
            'matchedUser.memberProfile.region',
            'matchedUser.memberProfile.companyInterestTypes',
            'oneToOneRequest',
        ]);

        $slots = AvailabilitySlot::query()
            ->where('user_id', $memberMatch->matched_user_id)
            ->where('is_active', true)
            ->orderBy('weekday')->orderBy('starts_at')
            ->get();

        return view('kmatch.show', [
            'match'           => $memberMatch,
            'other'           => $memberMatch->matchedUser,
            'slots'           => $slots,
            'canReportNoResp' => $this->kmatch->canReportNoResponse($memberMatch),
            'iWrote'          => $this->kmatch->hasWritten($memberMatch->user_id, $memberMatch->matched_user_id, $memberMatch->created_at),
            'mutual'          => $this->kmatch->mutualConnections($memberMatch->user_id, $memberMatch->matched_user_id),
            'otherLevel'      => app(KMatchReliability::class)->publicLevel($memberMatch->matched_user_id),
        ]);
    }

    public function decline(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        abort_unless($memberMatch->isOpen(), 422);

        $data = $request->validate([
            'decline_reason' => ['required', Rule::in(MemberMatch::DECLINE_REASONS)],
        ]);

        $created = $this->kmatch->decline($memberMatch, $data['decline_reason']);

        return redirect()->route('kmatch.index')->with('success', __('kmatch.declined_done', [
            'more' => $created > 0 ? __('kmatch.declined_more') : __('kmatch.declined_nomore'),
        ]));
    }

    public function postpone(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        $left = $memberMatch->postponeWeeksLeft();
        abort_unless($left > 0, 422);

        $data = $request->validate([
            'weeks' => ['required', 'integer', 'between:1,' . $left],
        ]);

        $this->kmatch->postpone($memberMatch, (int) $data['weeks']);

        return back()->with('success', __('kmatch.postpone_done', [
            'date' => $memberMatch->fresh()->expires_at->translatedFormat('j F Y'),
        ]));
    }

    public function noResponse(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        abort_unless($this->kmatch->canReportNoResponse($memberMatch), 422);

        $created = $this->kmatch->reportNoResponse($memberMatch);

        return redirect()->route('kmatch.index')->with('success', __('kmatch.no_response_done', [
            'more' => $created > 0 ? __('kmatch.declined_more') : __('kmatch.declined_nomore'),
        ]));
    }

    public function feedback(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        abort_unless($memberMatch->canGiveFeedback(), 422);

        $lowRating = (int) $request->input('feedback_rating') <= MemberMatch::REPLACEMENT_MAX_RATING;
        $wantsReplacement = $lowRating && $request->boolean('another');

        $data = $request->validate([
            'feedback_rating'      => ['required', 'integer', 'between:1,5'],
            'feedback_opportunity' => ['nullable', 'boolean'],
            'feedback_note'        => $wantsReplacement
                ? ['required', 'string', 'min:' . MemberMatch::REPLACEMENT_MIN_REASON, 'max:1000']
                : ['nullable', 'string', 'max:1000'],
            'another'              => ['nullable', 'boolean'],
        ], [
            'feedback_note.required' => __('kmatch.replacement_reason_required', ['min' => MemberMatch::REPLACEMENT_MIN_REASON]),
            'feedback_note.min'      => __('kmatch.replacement_reason_required', ['min' => MemberMatch::REPLACEMENT_MIN_REASON]),
        ]);

        $this->kmatch->saveFeedback($memberMatch, [
            'rating'      => (int) $data['feedback_rating'],
            'opportunity' => array_key_exists('feedback_opportunity', $data) && $data['feedback_opportunity'] !== null
                ? (bool) $data['feedback_opportunity'] : null,
            'note'        => $data['feedback_note'] ?? null,
            'another'     => $request->boolean('another'),
        ]);

        return back()->with('success', __('kmatch.feedback_done'));
    }

    private function authorizeMatch(Request $request, MemberMatch $match): void
    {
        abort_unless($match->user_id === $request->user()->id, 403);
    }
}

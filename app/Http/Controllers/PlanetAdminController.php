<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\ChapterJoinRequest;
use App\Models\Event;
use App\Models\MembershipApplication;
use App\Models\PlanetAnnouncement;
use App\Models\User;
use App\Notifications\PlanetAnnouncementNotification;
use App\Services\PlanetMembership;
use App\Support\PlanetAccess;
use App\Support\PlanetLeaders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * Gestione Pianeta: il pannello del leader.
 * Ogni sezione e ogni azione richiede il permesso corrispondente (App\Support\PlanetAccess).
 */
class PlanetAdminController extends Controller
{
    public const SECTIONS = ['richieste', 'membri', 'eventi', 'comunicazioni', 'impostazioni'];

    public function __construct(private readonly PlanetMembership $membership) {}

    /** Apre il Pianeta attivo, se lo gestisci, altrimenti il primo che gestisci. */
    public function index(Request $request): RedirectResponse
    {
        $ids = PlanetAccess::chapterIds($request->user());
        abort_if($ids === [], 403);

        $active = $request->user()->activePlanetId();

        return redirect()->route('planet-admin.show', in_array($active, $ids, true) ? $active : $ids[0]);
    }

    public function show(Request $request, Chapter $chapter, ?string $section = null): View
    {
        $user = $request->user();
        $allowed = $this->allowedSections($user, $chapter);
        abort_if($allowed === [], 403);

        $section ??= $allowed[0];
        abort_unless(in_array($section, $allowed, true), 403);

        $data = match ($section) {
            'richieste' => [
                'applications' => MembershipApplication::query()->pending()->with('presenter:id,name')
                    ->where('chapter_id', $chapter->id)->oldest()->get(),
                'joinRequests' => $this->openRequests($chapter)
                    ->with(['user.memberProfile.profession', 'invitedBy:id,name'])->oldest()->get(),
                'memberIds' => $chapter->activeMembers()->pluck('users.id')->all(),
            ],
            'membri' => [
                'members' => $chapter->activeMembers()->with(['memberProfile.profession', 'memberOnepage'])->orderBy('name')->paginate(50),
                'protectedIds' => $this->protectedIds($chapter),
            ],
            'eventi' => [
                'events' => Event::query()->where('chapter_id', $chapter->id)
                    ->withCount('attendingRegistrations')->latest('starts_at')->paginate(20),
            ],
            'comunicazioni' => [
                'announcements' => PlanetAnnouncement::query()->with('author:id,name')
                    ->where('chapter_id', $chapter->id)->latest('id')->paginate(10),
            ],
            'impostazioni' => ['professions' => $this->professionCounts($chapter)],
        };

        return view('planet-admin.show', $data + [
            'chapter' => $chapter,
            'section' => $section,
            'sections' => $allowed,
            'memberCount' => $chapter->activeMembers()->count(),
            'todo' => in_array('richieste', $allowed, true)
                ? MembershipApplication::query()->pending()->where('chapter_id', $chapter->id)->count() + $this->openRequests($chapter)->count()
                : 0,
            'chapters' => Chapter::query()->whereIn('id', PlanetAccess::chapterIds($user))->orderBy('name')->get(['id', 'name']),
            'canLimits' => PlanetAccess::can($user, $chapter->id, PlanetAccess::LIMITS),
            'canEdit' => PlanetAccess::can($user, $chapter->id, PlanetAccess::EDIT),
        ]);
    }

    // ── Richieste e candidature ──────────────────────────────────────────────

    public function decideRequest(Request $request, Chapter $chapter, ChapterJoinRequest $joinRequest, string $decision): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::APPROVE);
        abort_unless((int) $joinRequest->chapter_id === $chapter->id, 404);
        abort_if($joinRequest->user_id === $request->user()->id, 403);

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        if ($decision === 'accetta') {
            $done = $this->membership->approveRequest($joinRequest, $request->user());
        } else {
            // Chi è già membro (professione oltre il limite) può essere tolto solo da chi gestisce i membri
            if ($chapter->hasActiveMember($joinRequest->user_id)) {
                $this->ensure($request, $chapter, PlanetAccess::MEMBERS);
                abort_if(in_array($joinRequest->user_id, $this->protectedIds($chapter), true), 403);
            }
            $done = $this->membership->rejectRequest($joinRequest, $request->user(), $reason);
        }

        return $this->decided($done, $decision);
    }

    public function decideApplication(Request $request, Chapter $chapter, MembershipApplication $application, string $decision): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::APPROVE);
        abort_unless((int) $application->chapter_id === $chapter->id, 404);

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        if ($decision === 'rifiuta') {
            return $this->decided(
                $this->membership->rejectApplication($application, $request->user(), $reason, includeReason: filled($reason)),
                $decision
            );
        }

        return match ($this->membership->approveApplication($application, $chapter->id, $request->user())) {
            'approved' => back()->with('success', __('planet_admin.application_approved', ['email' => $application->email])),
            'approved_no_mail' => back()->with('error', __('planet_admin.application_approved_no_mail', ['email' => $application->email])),
            'email_exists' => back()->with('error', __('planet_admin.application_email_exists')),
            default => back()->with('error', __('planet_admin.already_decided')),
        };
    }

    private function decided(bool $done, string $decision): RedirectResponse
    {
        return $done
            ? back()->with('success', __('planet_admin.decided_' . $decision))
            : back()->with('error', __('planet_admin.already_decided'));
    }

    // ── Membri ───────────────────────────────────────────────────────────────

    public function removeMember(Request $request, Chapter $chapter, User $user): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::MEMBERS);
        abort_unless($chapter->hasActiveMember($user->id), 404);
        abort_if($user->id === $request->user()->id || in_array($user->id, $this->protectedIds($chapter), true), 403);

        $this->membership->remove($user, $chapter, $request->user());

        return back()->with('success', __('planet_admin.member_removed', ['name' => $user->name]));
    }

    // ── Comunicazioni ────────────────────────────────────────────────────────

    public function announce(Request $request, Chapter $chapter): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::ANNOUNCE);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'sent_by_email' => ['nullable', 'boolean'],
        ]);

        $recipients = $chapter->activeMembers()->where('users.id', '!=', $request->user()->id)->get();

        $announcement = PlanetAnnouncement::query()->create([
            'chapter_id' => $chapter->id,
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'sent_by_email' => $request->boolean('sent_by_email'),
            'recipients_count' => $recipients->count(),
        ]);

        try {
            Notification::send($recipients, new PlanetAnnouncementNotification($announcement));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('planet_admin.announcement_partial'));
        }

        return back()->with('success', trans_choice('planet_admin.announcement_sent', $recipients->count(), ['n' => $recipients->count()]));
    }

    public function destroyAnnouncement(Request $request, Chapter $chapter, PlanetAnnouncement $announcement): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::ANNOUNCE);
        abort_unless((int) $announcement->chapter_id === $chapter->id, 404);

        $announcement->delete();

        return back()->with('success', __('planet_admin.announcement_deleted'));
    }

    /** Pagina per i membri: le comunicazioni del loro Pianeta. */
    public function announcements(Request $request, Chapter $chapter): View
    {
        abort_unless(
            $chapter->hasActiveMember($request->user()->id)
                || PlanetAccess::can($request->user(), $chapter->id, PlanetAccess::ANNOUNCE),
            403
        );

        return view('planet-admin.announcements', [
            'chapter' => $chapter,
            'announcements' => PlanetAnnouncement::query()->with('author:id,name')
                ->where('chapter_id', $chapter->id)->latest('id')->paginate(10),
        ]);
    }

    // ── Limiti e scheda ──────────────────────────────────────────────────────

    public function updateLimits(Request $request, Chapter $chapter): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::LIMITS);

        $data = $request->validate([
            'max_members' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_members_per_profession' => ['required', 'integer', 'between:1,5'],
        ]);

        $chapter->update([
            'max_members' => $data['max_members'] ?? null,
            'max_members_per_profession' => $data['max_members_per_profession'],
            'enforce_profession_limit' => $request->boolean('enforce_profession_limit'),
        ]);

        return back()->with('success', __('planet_admin.saved'));
    }

    public function updateDetails(Request $request, Chapter $chapter): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::EDIT);

        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:3000'],
            'cover_image' => ['nullable', 'image', 'max:4096'],
        ]);

        $changes = ['description' => $data['description'] ?? null];
        if ($request->hasFile('cover_image')) {
            $changes['cover_image'] = $request->file('cover_image')->store('chapters/covers', 'public');
        }
        $chapter->update($changes);

        return back()->with('success', __('planet_admin.saved'));
    }

    // ── Interni ──────────────────────────────────────────────────────────────

    private function ensure(Request $request, Chapter $chapter, string $permission): void
    {
        abort_unless(PlanetAccess::can($request->user(), $chapter->id, $permission), 403);
    }

    /** @return array<int, string> */
    private function allowedSections(User $user, Chapter $chapter): array
    {
        $can = fn (string $permission) => PlanetAccess::can($user, $chapter->id, $permission);

        return array_keys(array_filter([
            'richieste' => $can(PlanetAccess::APPROVE),
            'membri' => $can(PlanetAccess::MEMBERS),
            'eventi' => $can(PlanetAccess::EVENTS),
            'comunicazioni' => $can(PlanetAccess::ANNOUNCE),
            'impostazioni' => $can(PlanetAccess::LIMITS) || $can(PlanetAccess::EDIT),
        ]));
    }

    private function openRequests(Chapter $chapter)
    {
        return ChapterJoinRequest::query()->where('chapter_id', $chapter->id)->whereIn('status', PlanetMembership::OPEN);
    }

    /** Leader e admin non si possono togliere dal pannello: lo fa solo l'admin da /admin. @return array<int> */
    private function protectedIds(Chapter $chapter): array
    {
        $admins = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['super-admin', 'admin-community']))->pluck('id');

        return $chapter->leaders()->pluck('users.id')
            ->merge(DB::table('chapter_member_roles')->where('chapter_id', $chapter->id)->pluck('user_id')
                ->filter(fn ($id) => in_array($chapter->id, PlanetLeaders::chapterIds(User::query()->findOrFail($id)), true)))
            ->push($chapter->leader_id)
            ->merge($admins)
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function professionCounts(Chapter $chapter)
    {
        return DB::table('member_profiles')
            ->join('professions', 'professions.id', '=', 'member_profiles.profession_id')
            ->join('chapter_members', fn ($join) => $join->on('chapter_members.user_id', '=', 'member_profiles.user_id')
                ->where('chapter_members.chapter_id', $chapter->id)->where('chapter_members.status', 'active'))
            ->groupBy('professions.name')
            ->orderByDesc('total')->orderBy('professions.name')
            ->get(['professions.name', DB::raw('count(*) as total')]);
    }
}

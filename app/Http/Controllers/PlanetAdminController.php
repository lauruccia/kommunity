<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\ChapterJoinRequest;
use App\Models\Event;
use App\Models\MembershipApplication;
use App\Models\PlanetAnnouncement;
use App\Models\User;
use App\Models\PlanetLog;
use App\Models\PlanetRole;
use App\Models\Profession;
use App\Models\SubscriptionDiscountCode;
use App\Models\SubscriptionPlan;
use App\Services\DiscountCodes;
use App\Services\PlanetAnnouncements;
use App\Services\PlanetMembership;
use App\Services\PlanetReminders;
use App\Support\PlanetAccess;
use App\Support\PlanetLeaders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gestione Pianeta: il pannello del leader.
 * Ogni sezione e ogni azione richiede il permesso corrispondente (App\Support\PlanetAccess).
 */
class PlanetAdminController extends Controller
{
    public const SECTIONS = ['richieste', 'membri', 'eventi', 'comunicazioni', 'codici', 'storico', 'impostazioni'];

    public function __construct(private readonly PlanetMembership $membership, private readonly PlanetAnnouncements $sender) {}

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
                    ->with(['user.memberProfile.profession', 'invitedBy:id,name', 'proposedChapter:id,name'])
                    ->orderBy('waitlist_position')->orderBy('id')->get(),
                'proposable' => $this->openRequests($chapter)->exists() ? $this->proposable($user, $chapter) : collect(),
                // Chi è già in un altro Pianeta non ha bisogno di proposte
                'withoutPlanet' => User::query()->whereIn('id', $this->openRequests($chapter)->select('user_id'))->whereDoesntHave('planets')->pluck('id')->all(),
                'memberIds' => $chapter->activeMembers()->pluck('users.id')->all(),
            ],
            'membri' => [
                'members' => $this->membersQuery($chapter, $search = trim($request->string('q')->limit(80, '')))
                    ->with(['memberProfile.profession', 'memberOnepage'])->orderBy('name')->paginate(50)->withQueryString(),
                'search' => $search,
                'memberRoles' => DB::table('chapter_member_roles')->where('chapter_id', $chapter->id)->pluck('role_id', 'user_id'),
                'roleNames' => PlanetRole::query()->pluck('name', 'id'),
                'assignable' => PlanetAccess::assignableRoles($user, $chapter->id),
                'canRoles' => PlanetAccess::can($user, $chapter->id, PlanetAccess::ROLES),
                'canRemove' => PlanetAccess::can($user, $chapter->id, PlanetAccess::MEMBERS),
                'protectedIds' => $this->protectedIds($chapter),
            ],
            'eventi' => [
                'events' => Event::query()->where('chapter_id', $chapter->id)
                    ->withCount('attendingRegistrations')->latest('starts_at')->paginate(20),
            ],
            'comunicazioni' => [
                'announcements' => PlanetAnnouncement::query()->with('author:id,name')
                    ->withCount('readers')->where('chapter_id', $chapter->id)
                    ->orderByRaw('sent_at is null desc')->orderByDesc('sent_at')->orderBy('send_at')->paginate(10),
                'professions' => $this->memberProfessions($chapter),
                'professionNames' => Profession::query()->pluck('name', 'id'),
            ],
            'codici' => [
                'codes' => $codes = app(DiscountCodes::class)->current($chapter, $user),
                'messages' => $codes->mapWithKeys(fn (SubscriptionDiscountCode $code) => [$code->id => app(DiscountCodes::class)->message($code, $user)]),
                'plansReady' => SubscriptionPlan::query()->where('is_active', true)->where('price_yearly', '>', 0)->exists(),
                'yearlyPrice' => DiscountCodes::yearlyPrice(),
            ],
            'storico' => [
                'logs' => PlanetLog::query()->with(['actor:id,name', 'subject:id,name'])
                    ->where('chapter_id', $chapter->id)->latest('created_at')->latest('id')->paginate(30),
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

    /** Propone a chi è in attesa un altro Pianeta con posti liberi. Decide la persona. */
    public function propose(Request $request, Chapter $chapter, ChapterJoinRequest $joinRequest): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::APPROVE);
        abort_unless((int) $joinRequest->chapter_id === $chapter->id && $joinRequest->user, 404);
        abort_unless(in_array($joinRequest->status, PlanetMembership::OPEN, true) && ! $joinRequest->user->planets()->exists(), 403);

        $options = $this->proposable($request->user(), $chapter);
        $data = $request->validate(['chapter_id' => ['required', 'integer', Rule::in($options->pluck('id'))]]);
        $this->membership->propose($joinRequest, $options->firstWhere('id', (int) $data['chapter_id']), $request->user());

        return back()->with('success', __('planet_admin.proposed'));
    }

    /** La persona in attesa risponde alla proposta dalla sua dashboard. */
    public function answerProposal(Request $request, ChapterJoinRequest $joinRequest, string $answer): RedirectResponse
    {
        abort_unless($joinRequest->user_id === $request->user()->id, 403);
        abort_unless(in_array($joinRequest->status, PlanetMembership::OPEN, true), 404);

        $name = $joinRequest->proposedChapter?->name;
        $entered = $this->membership->answerProposal($joinRequest, $answer === 'accetta');

        return match (true) {
            $entered => redirect()->route('dashboard')->with('success', __('planet_admin.proposal_entered', ['planet' => $name])),
            $answer === 'accetta' => redirect()->route('dashboard')->with('error', __('planet_admin.proposal_gone')),
            default => redirect()->route('dashboard')->with('success', __('planet_admin.proposal_declined')),
        };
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

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;
        $this->membership->remove($user, $chapter, $request->user(), $reason);

        return back()->with('success', __('planet_admin.member_removed', ['name' => $user->name]));
    }

    /** Assegna o toglie un ruolo: solo quelli che chi decide può dare, mai a sé stesso o a un leader. */
    public function updateRole(Request $request, Chapter $chapter, User $user): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::ROLES);
        abort_unless($chapter->hasActiveMember($user->id), 404);
        abort_if($user->id === $request->user()->id || in_array($user->id, $this->protectedIds($chapter), true), 403);

        $assignable = PlanetAccess::assignableRoles($request->user(), $chapter->id);
        $current = $user->planetRole($chapter->id);
        abort_if($current && ! $assignable->contains('id', $current->id), 403);

        $data = $request->validate(['role_id' => ['nullable', 'integer', Rule::in($assignable->pluck('id'))]]);
        $this->membership->setRole($user, $chapter, $assignable->firstWhere('id', $data['role_id'] ?? null), $request->user());

        return back()->with('success', __('planet_admin.saved'));
    }

    public function exportMembers(Request $request, Chapter $chapter): BinaryFileResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::MEMBERS);

        $roles = DB::table('chapter_member_roles as cmr')->join('planet_roles as pr', 'pr.id', '=', 'cmr.role_id')
            ->where('cmr.chapter_id', $chapter->id)->pluck('pr.name', 'cmr.user_id');
        $members = $this->membersQuery($chapter, trim($request->string('q')->limit(80, '')))
            ->with(['memberProfile.profession', 'memberProfile.city'])->orderBy('name')->get();

        // StringCell: un nome che inizia con "=" resta testo e non diventa una formula
        $row = fn (array $values) => new Row(array_map(fn ($v) => new StringCell((string) $v, null), $values));

        $path = tempnam(sys_get_temp_dir(), 'membri');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow($row(array_map(fn ($k) => __('planet_admin.export_' . $k), ['name', 'profession', 'company', 'city', 'role', 'since', 'email', 'phone'])));
        foreach ($members as $m) {
            $p = $m->memberProfile;
            $writer->addRow($row([
                $m->name,
                $p?->profession?->name ?? $p?->profession_other,
                $p?->company_name,
                $p?->city?->name,
                $roles[$m->id] ?? '',
                $m->pivot->joined_at ? Carbon::parse($m->pivot->joined_at)->format('d/m/Y') : '',
                // Contatti solo se la persona li mostra nel profilo
                $p?->show_email ? $m->email : '',
                $p?->show_phone ? $p->phone : '',
            ]));
        }
        $writer->close();

        return response()->download($path, 'membri-' . Str::slug($chapter->name) . '-' . now()->format('Y-m-d') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    // ── Comunicazioni ────────────────────────────────────────────────────────

    public function announce(Request $request, Chapter $chapter): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::ANNOUNCE);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'sent_by_email' => ['nullable', 'boolean'],
            'profession_ids' => ['nullable', 'array'],
            'profession_ids.*' => ['integer', Rule::in($this->memberProfessions($chapter)->pluck('id'))],
            'send_at' => ['nullable', 'date', 'after:now', 'before:' . now()->addYear()->toDateString()],
        ]);

        $announcement = PlanetAnnouncement::query()->create([
            'chapter_id' => $chapter->id,
            'user_id' => $request->user()->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'sent_by_email' => $request->boolean('sent_by_email'),
            'profession_ids' => array_map('intval', $data['profession_ids'] ?? []) ?: null,
            'send_at' => $data['send_at'] ?? null,
        ]);

        if ($announcement->send_at) {
            return back()->with('success', __('planet_admin.announcement_scheduled', ['when' => $announcement->send_at->format('d/m/Y H:i')]));
        }

        try {
            $count = (int) $this->sender->send($announcement);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('planet_admin.announcement_partial'));
        }

        return back()->with('success', trans_choice('planet_admin.announcement_sent', $count, ['n' => $count]));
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
        $user = $request->user();
        $manages = PlanetAccess::can($user, $chapter->id, PlanetAccess::ANNOUNCE);
        abort_unless($manages || $chapter->hasActiveMember($user->id), 403);

        $announcements = PlanetAnnouncement::query()->sent()->with('author:id,name')
            ->where('chapter_id', $chapter->id)
            ->when(! $manages, fn ($q) => $q->for($user))
            ->latest('sent_at')->paginate(10);
        $this->sender->markRead($announcements, $user);

        return view('planet-admin.announcements', [
            'chapter' => $chapter,
            'announcements' => $announcements,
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

        if ($chapter->wasChanged(['max_members', 'max_members_per_profession', 'enforce_profession_limit'])) {
            PlanetLog::record($chapter->id, 'limits', $request->user(), note: __('planet_admin.log_limits_note', [
                'max' => $chapter->max_members ?? __('planet_admin.no_limit', [], 'it'),
                'profession' => $chapter->enforce_profession_limit ? $chapter->max_members_per_profession : __('planet_admin.no_limit', [], 'it'),
            ], 'it'));
            app(PlanetReminders::class)->freeSeats($chapter);
        }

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

    // ── Codici sconto per l'abbonamento ──────────────────────────────────────

    /** Voce di menu "Codici sconto": apre i codici del Pianeta attivo, o del primo in cui li può vedere. */
    public function discounts(Request $request): RedirectResponse
    {
        $ids = PlanetAccess::chapterIds($request->user(), PlanetAccess::DISCOUNTS);
        abort_if($ids === [], 403);
        $active = $request->user()->activePlanetId();

        return redirect()->route('planet-admin.show', [in_array($active, $ids, true) ? $active : $ids[0], 'codici']);
    }

    public function replaceDiscount(Request $request, Chapter $chapter, SubscriptionDiscountCode $code): RedirectResponse
    {
        $this->ensure($request, $chapter, PlanetAccess::DISCOUNTS);
        // Un doppio clic arriva qui con il codice già sostituito
        abort_unless($code->chapter_id === $chapter->id && $code->newQuery()->usable()->whereKey($code->id)->exists(), 404);

        $new = app(DiscountCodes::class)->replace($code, $request->user());

        return back()->with('success', __('discount_codes.replaced', ['code' => $new->code]));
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
            'membri' => $can(PlanetAccess::MEMBERS) || $can(PlanetAccess::ROLES),
            'eventi' => $can(PlanetAccess::EVENTS),
            'comunicazioni' => $can(PlanetAccess::ANNOUNCE),
            'codici' => $can(PlanetAccess::DISCOUNTS),
            'storico' => $can(PlanetAccess::APPROVE) || $can(PlanetAccess::MEMBERS),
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

        return $chapter->leaders()->pluck('users.id')
            ->merge(PlanetLeaders::byRole($chapter->id))
            ->push($chapter->leader_id)
            ->merge(PlanetAccess::admins()->pluck('id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Membri attivi, filtrati per nome, azienda o professione. */
    private function membersQuery(Chapter $chapter, string $search)
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';

        return $chapter->activeMembers()->when($search !== '', fn ($query) => $query->where(fn (Builder $q) => $q
            ->where('users.name', 'like', $like)
            ->orWhereHas('memberProfile', fn (Builder $p) => $p->where(fn (Builder $w) => $w
                ->where('company_name', 'like', $like)
                ->orWhere('profession_other', 'like', $like)
                ->orWhereHas('profession', fn (Builder $r) => $r->where('name', 'like', $like))
                ->orWhereHas('professions', fn (Builder $r) => $r->where('professions.name', 'like', $like))))));
    }

    /** Professioni presenti nel Pianeta (principale e secondarie). */
    private function memberProfessions(Chapter $chapter): Collection
    {
        $profiles = DB::table('member_profiles')->whereIn('user_id', DB::table('chapter_members')
            ->where('chapter_id', $chapter->id)->where('status', 'active')->select('user_id'));

        return Profession::query()
            ->whereIn('id', (clone $profiles)->whereNotNull('profession_id')->select('profession_id'))
            ->orWhereHas('memberProfiles', fn ($q) => $q->whereIn('member_profiles.id', (clone $profiles)->select('id')))
            ->orderBy('name')->get(['id', 'name']);
    }

    private function proposable(User $user, Chapter $chapter): Collection
    {
        return $this->membership->proposable($chapter, inviteOnlyToo: PlanetLeaders::isAdmin($user));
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

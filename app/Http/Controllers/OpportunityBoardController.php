<?php

namespace App\Http\Controllers;

use App\Models\ChapterMember;
use App\Models\OpportunityPost;
use App\Services\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Bacheca opportunità del Pianeta (flag opportunity_board): annunci "cerco / offro"
 * visibili ai membri attivi del Pianeta attivo; la risposta apre una conversazione privata.
 */
class OpportunityBoardController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureEnabled();
        $user = $request->user();
        $chapterId = $this->activeChapterId($request);
        $filter = in_array($request->query('tipo'), ['cerco', 'offro', 'miei'], true) ? $request->query('tipo') : 'tutti';

        $posts = null;
        $counts = ['tutti' => 0, 'cerco' => 0, 'offro' => 0, 'miei' => 0];
        if ($chapterId) {
            $base = OpportunityPost::query()->where('chapter_id', $chapterId);
            $counts = [
                'tutti' => (clone $base)->open()->count(),
                'cerco' => (clone $base)->open()->where('type', OpportunityPost::SEEK)->count(),
                'offro' => (clone $base)->open()->where('type', OpportunityPost::OFFER)->count(),
                'miei' => (clone $base)->where('user_id', $user->id)->count(),
            ];

            $posts = (clone $base)
                ->with('user:id,name', 'user.memberProfile:id,user_id,avatar,logo,company_name', 'user.memberProfile.professions:id,name')
                ->when($filter === 'miei', fn ($q) => $q->where('user_id', $user->id), fn ($q) => $q->open())
                ->when($filter === 'cerco', fn ($q) => $q->where('type', OpportunityPost::SEEK))
                ->when($filter === 'offro', fn ($q) => $q->where('type', OpportunityPost::OFFER))
                ->latest()
                ->paginate(20)
                ->withQueryString();
        }

        return view('board.index', [
            'chapter' => $chapterId ? \App\Models\Chapter::find($chapterId) : null,
            'posts' => $posts,
            'filter' => $filter,
            'counts' => $counts,
            'canModerate' => $chapterId ? $this->canModerate($request, $chapterId) : false,
            'expireDays' => $this->expireDays(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        $chapterId = $this->activeChapterId($request);
        abort_unless($chapterId, 403);

        $data = $request->validate([
            'type' => ['required', Rule::in(OpportunityPost::TYPES)],
            'title' => ['required', 'string', 'min:5', 'max:140'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $max = (int) (Features::settings('opportunity_board')['max_open_per_user'] ?? 5);
        $open = OpportunityPost::query()->where('user_id', $request->user()->id)->open()->count();
        if ($max > 0 && $open >= $max) {
            return back()->withInput()->with('error', __('board.too_many', ['n' => $max]));
        }

        OpportunityPost::create($data + [
            'chapter_id' => $chapterId,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addDays($this->expireDays()),
        ]);

        return redirect()->route('board.index')->with('success', __('board.published'));
    }

    /** Risposta diretta: apre (o riprende) la conversazione privata con l'autore. */
    public function reply(Request $request, OpportunityPost $post)
    {
        $this->ensureEnabled();
        abort_unless($this->isActiveMember($request->user()->id, $post->chapter_id), 403);
        abort_if($post->user_id === $request->user()->id, 422);

        if (! $post->isOpen()) {
            return redirect()->route('board.index')->with('error', __('board.closed_error'));
        }

        $data = $request->validate(['message' => ['required', 'string', 'min:2', 'max:2000']]);

        $prefix = __('board.reply_prefix_' . $post->type, ['title' => $post->title]);
        $request->merge([
            'recipient_id' => $post->user_id,
            'message' => $prefix . "\n\n" . trim($data['message']),
        ]);

        $response = app(ConversationController::class)->start($request);
        $post->increment('replies_count');

        return $response->with('success', __('board.reply_sent'));
    }

    public function close(Request $request, OpportunityPost $post): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorizeOwnerOrModerator($request, $post);
        $post->update(['closed_at' => now()]);

        return back()->with('success', __('board.closed'));
    }

    public function destroy(Request $request, OpportunityPost $post): RedirectResponse
    {
        $this->ensureEnabled();
        $this->authorizeOwnerOrModerator($request, $post);
        $post->delete();

        return back()->with('success', __('board.deleted'));
    }

    private function ensureEnabled(): void
    {
        abort_unless(Features::enabled('opportunity_board'), 404);
    }

    private function expireDays(): int
    {
        return max(1, (int) (Features::settings('opportunity_board')['expire_days'] ?? 30));
    }

    /** Pianeta attivo dell'utente, solo se ne è membro attivo. */
    private function activeChapterId(Request $request): ?int
    {
        $id = $request->user()->activePlanetId();

        return $id && $this->isActiveMember($request->user()->id, $id) ? (int) $id : null;
    }

    private function isActiveMember(int $userId, int $chapterId): bool
    {
        return ChapterMember::query()->where('chapter_id', $chapterId)->where('user_id', $userId)->where('status', 'active')->exists();
    }

    private function canModerate(Request $request, int $chapterId): bool
    {
        $user = $request->user();

        return $user->hasAnyRole(['super-admin', 'admin-community'])
            || in_array($chapterId, \App\Support\PlanetLeaders::chapterIds($user), true);
    }

    private function authorizeOwnerOrModerator(Request $request, OpportunityPost $post): void
    {
        abort_unless($post->user_id === $request->user()->id || $this->canModerate($request, (int) $post->chapter_id), 403);
    }
}

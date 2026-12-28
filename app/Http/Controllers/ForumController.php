<?php

namespace App\Http\Controllers;

use App\Models\ForumCategory;
use App\Models\ForumCategoryProposal;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\ForumReplyNotification;
use Illuminate\Contracts\View\View;
use App\Services\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class ForumController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'category' => ['nullable', 'exists:forum_categories,id'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        // Pianeta attivo: il forum è scopato per Pianeta.
        $activePlanetId = $request->user()->memberProfile?->active_chapter_id;

        $threadsQuery = ForumThread::query()
            ->with([
                'category',
                'user.memberProfile',
                'latestPost.user.memberProfile',
            ])
            ->withCount('posts')
            ->when($activePlanetId, fn ($q) => $q->where('chapter_id', $activePlanetId))
            ->orderByDesc('is_pinned')
            ->latest();

        $categories = ForumCategory::query()
            ->withCount(['threads' => fn ($q) =>
                $q->when($activePlanetId, fn ($q) => $q->where('chapter_id', $activePlanetId))
            ])
            ->with([
                'threads' => fn ($query) => $query
                    ->with(['latestPost.user.memberProfile'])
                    ->withCount('posts')
                    ->when($activePlanetId, fn ($q) => $q->where('chapter_id', $activePlanetId))
                    ->latest()
                    ->limit(1),
            ])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $postCountsByCategory = ForumPost::query()
            ->join('forum_threads', 'forum_threads.id', '=', 'forum_posts.forum_thread_id')
            ->when($activePlanetId, fn ($q) => $q->where('forum_threads.chapter_id', $activePlanetId))
            ->selectRaw('forum_threads.forum_category_id as category_id, count(forum_posts.id) as posts_count')
            ->groupBy('forum_threads.forum_category_id')
            ->pluck('posts_count', 'category_id');

        $categories->each(function (ForumCategory $category) use ($postCountsByCategory): void {
            $category->setAttribute('posts_count', (int) ($postCountsByCategory[$category->id] ?? 0));
        });

        $planetThreadScope = fn ($q) => $q->when($activePlanetId, fn ($q) => $q->where('chapter_id', $activePlanetId));

        $cacheKey = 'forum_stats_planet_' . ($activePlanetId ?? 'all');
        $stats = Cache::remember($cacheKey, 600, function () use ($activePlanetId, $planetThreadScope): array {
            return [
                'threads'        => ForumThread::query()->tap($planetThreadScope)->count(),
                'posts'          => ForumPost::query()
                    ->join('forum_threads', 'forum_threads.id', '=', 'forum_posts.forum_thread_id')
                    ->when($activePlanetId, fn ($q) => $q->where('forum_threads.chapter_id', $activePlanetId))
                    ->count(),
                'members'        => User::query()->count(),
                'active_members' => ForumPost::query()
                    ->join('forum_threads', 'forum_threads.id', '=', 'forum_posts.forum_thread_id')
                    ->when($activePlanetId, fn ($q) => $q->where('forum_threads.chapter_id', $activePlanetId))
                    ->distinct('forum_posts.user_id')->count('forum_posts.user_id'),
            ];
        });

        $featuredThreads = ForumThread::query()
            ->with(['category', 'user.memberProfile', 'latestPost.user.memberProfile'])
            ->when($activePlanetId, fn ($q) => $q->where('chapter_id', $activePlanetId))
            ->withCount('posts')
            ->orderByDesc('is_pinned')
            ->latest()
            ->limit(3)
            ->get();

        if (! empty($filters['category'])) {
            $threadsQuery->where('forum_category_id', $filters['category']);
        }

        if (! empty($filters['search'])) {
            $threadsQuery->where(function ($query) use ($filters): void {
                $query
                    ->where('title', 'like', '%'.$filters['search'].'%')
                    ->orWhere('excerpt', 'like', '%'.$filters['search'].'%')
                    ->orWhereHas('posts', fn ($postQuery) => $postQuery->where('content', 'like', '%'.$filters['search'].'%'));
            });
        }

        return view('forum.index', [
            'categories' => $categories,
            'threads' => $threadsQuery
                ->paginate(12)
                ->withQueryString(),
            'filters' => $filters,
            'proposalCount' => ForumCategoryProposal::query()
                ->where('user_id', $request->user()->id)
                ->count(),
            'stats' => $stats,
            'featuredThreads' => $featuredThreads,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'forum_category_id' => ['required', 'exists:forum_categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:5000'],
        ]);

        $thread = ForumThread::query()->create([
            'forum_category_id' => $data['forum_category_id'],
            'user_id'           => $request->user()->id,
            'chapter_id'        => $request->user()->memberProfile?->active_chapter_id,
            'title'             => $data['title'],
            'slug'              => Str::slug($data['title']).'-'.Str::lower(Str::random(6)),
            'excerpt'           => Str::limit(strip_tags($data['content']), 150),
        ]);

        ForumPost::query()->create([
            'forum_thread_id' => $thread->id,
            'user_id' => $request->user()->id,
            'content' => $data['content'],
        ]);

        return redirect()->route('forum.show', $thread)->with('status', 'thread-created');
    }

    public function storeCategoryProposal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        ForumCategoryProposal::query()->create([
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => 'pending',
        ]);
        Activity::tellAdmins(new ActivityNotification('category_new', ['member' => $request->user()->name, 'name' => $data['name']], url('/admin/forum-category-proposals'), null, '💡'));

        return back()->with('status', 'forum-category-proposed');
    }

    public function show(ForumThread $thread): View
    {
        $this->abortIfThreadOutsideActivePlanet($thread, request()->user());

        $thread->load([
            'category',
            'user',
            'posts' => fn ($query) => $query
                ->whereNull('parent_id')
                ->with(['user.memberProfile.city', 'replies.user.memberProfile.city', 'parent.user'])
                ->oldest(),
        ]);

        return view('forum.show', ['thread' => $thread]);
    }

    public function reply(Request $request, ForumThread $thread): RedirectResponse
    {
        $this->abortIfThreadOutsideActivePlanet($thread, $request->user());
        abort_if($thread->is_locked, 403);

        $data = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', Rule::exists('forum_posts', 'id')],
        ]);

        $parent = null;

        if (! empty($data['parent_id'])) {
            $parent = ForumPost::query()
                ->where('forum_thread_id', $thread->id)
                ->findOrFail($data['parent_id']);
        }

        $post = ForumPost::query()->create([
            'forum_thread_id' => $thread->id,
            'user_id' => $request->user()->id,
            'parent_id' => $parent?->id,
            'content' => $data['content'],
        ]);

        $post->load('user');
        $this->notifyReply($thread, $post, $parent);

        return back()->with('status', 'thread-replied');
    }

    /**
     * Avvisa chi ha aperto la discussione, chi ha scritto il messaggio a cui si risponde e chi
     * ha già partecipato. Questi ultimi ricevono al massimo un'email al giorno per discussione.
     */
    private function notifyReply(ForumThread $thread, ForumPost $post, ?ForumPost $parent): void
    {
        $authorId = (int) $thread->user_id;
        $ids = ForumPost::query()->where('forum_thread_id', $thread->id)->distinct()->pluck('user_id')->push($authorId)
            ->map(fn ($id) => (int) $id)->unique()->reject(fn (int $id) => $id === (int) $post->user_id);

        foreach (User::query()->whereKey($ids)->with('memberProfile')->get() as $user) {
            // Chi nel frattempo è passato a un altro Pianeta non potrebbe aprire la discussione
            $planetId = $user->memberProfile?->active_chapter_id;
            $direct = $user->id === $authorId || $user->id === (int) $parent?->user_id;
            if (! $direct && $thread->chapter_id && $planetId && (int) $planetId !== (int) $thread->chapter_id) {
                continue;
            }
            $mail = $direct || Cache::add("forum_reply_mail:{$thread->id}:{$user->id}", true, now()->addDay());
            Activity::tell($user, new ForumReplyNotification($thread, $post, $user->id === $authorId, $mail));
        }
    }

    private function abortIfThreadOutsideActivePlanet(ForumThread $thread, User $user): void
    {
        $activePlanetId = $user->memberProfile?->active_chapter_id;

        abort_if(
            $thread->chapter_id !== null
            && $activePlanetId !== null
            && (int) $thread->chapter_id !== (int) $activePlanetId,
            404
        );
    }
}

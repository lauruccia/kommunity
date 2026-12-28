<?php

namespace App\Http\Controllers;

use App\Models\MemberContact;
use App\Models\User;
use App\Services\Features;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "I miei contatti": rubrica personale.
 *
 * L'elenco unisce in automatico i membri con cui hai avuto a che fare
 * (One-to-One, messaggi, match K-Match, referenze) e i contatti salvati
 * (anche esterni). Note, etichette e promemoria sono privati.
 */
class MyContactsController extends Controller
{
    public const MAX_TAGS = 6;

    public function index(Request $request): View
    {
        $this->ensureEnabled();
        $me = $request->user();

        $saved = MemberContact::query()
            ->where('owner_id', $me->id)
            ->with('contactUser:id,name,email', 'contactUser.memberProfile:id,user_id,avatar,logo,company_name,phone,show_phone,profession_other', 'contactUser.memberProfile.professions:id,name', 'contactUser.memberOnepage:id,user_id,slug')
            ->get();

        $interactions = $this->interactions($me->id);

        // Membro aperto da un profilo ("Salva nei contatti"): compare anche senza interazioni.
        $focusId = (int) $request->query('persona');
        if ($focusId && $focusId !== $me->id && ! isset($interactions[$focusId]) && User::query()->whereKey($focusId)->exists()) {
            $interactions[$focusId] = ['last_at' => null, 'kinds' => []];
        }

        $savedByUser = $saved->whereNotNull('contact_user_id')->keyBy('contact_user_id');
        $missingIds = array_diff(array_keys($interactions), $savedByUser->keys()->all());
        $users = User::query()->whereIn('id', $missingIds)
            ->with('memberProfile:id,user_id,avatar,logo,company_name,phone,show_phone,profession_other', 'memberProfile.professions:id,name', 'memberOnepage:id,user_id,slug')
            ->get(['id', 'name', 'email'])->keyBy('id');

        $rows = collect();
        foreach ($saved as $c) {
            $rows->push($this->row($c, $c->contactUser, $interactions[$c->contact_user_id] ?? null));
        }
        foreach ($missingIds as $uid) {
            if ($u = $users->get($uid)) {
                $rows->push($this->row(null, $u, $interactions[$uid]));
            }
        }

        // Filtri
        $q = mb_strtolower(trim((string) $request->query('q')));
        $tag = (string) $request->query('etichetta');
        $only = (string) $request->query('solo');
        $allTags = $rows->pluck('tags')->flatten()->filter()->unique()->sort()->values();

        $rows = $rows
            ->when($q !== '', fn (Collection $r) => $r->filter(fn ($row) => str_contains(mb_strtolower($row->name . ' ' . $row->company . ' ' . $row->profession . ' ' . $row->notes . ' ' . $row->met_at), $q)))
            ->when($tag !== '', fn (Collection $r) => $r->filter(fn ($row) => in_array($tag, $row->tags, true)))
            ->when($only === 'promemoria', fn (Collection $r) => $r->filter(fn ($row) => $row->remind_at !== null))
            ->when($only === 'esterni', fn (Collection $r) => $r->filter(fn ($row) => $row->external))
            ->sortBy(fn ($row) => [
                $row->user_id === $focusId && $focusId ? 0 : 1,
                $row->remind_at && $row->remind_at->lte(today()->addDays(7)) ? 0 : 1,
                $row->remind_at ? $row->remind_at->timestamp : PHP_INT_MAX,
                -($row->last_at?->timestamp ?? 0),
                mb_strtolower($row->name),
            ])
            ->values();

        $dueCount = MemberContact::query()->where('owner_id', $me->id)->whereNotNull('remind_at')->whereDate('remind_at', '<=', today())->count();

        return view('contacts.index', [
            'rows' => $rows,
            'allTags' => $allTags,
            'suggestedTags' => collect(MemberContact::SUGGESTED_TAGS)->map(fn ($k) => __('contacts.tag_' . $k))->all(),
            'filters' => ['q' => $request->query('q'), 'etichetta' => $tag, 'solo' => $only],
            'focusId' => $focusId,
            'dueCount' => $dueCount,
            'recentEvents' => $this->recentEvents($me->id),
        ]);
    }

    /** Salva note/etichette/promemoria su un membro (crea la voce se non c'è). */
    public function saveMember(Request $request, User $user): RedirectResponse
    {
        $this->ensureEnabled();
        abort_if($user->id === $request->user()->id, 422);

        $data = $this->validated($request, false);
        $contact = MemberContact::query()->firstOrNew(['owner_id' => $request->user()->id, 'contact_user_id' => $user->id]);
        $this->fill($contact, $data);
        $contact->save();

        return redirect()->to(route('contacts.index') . '#c-' . $contact->id)->with('success', __('contacts.saved'));
    }

    /** Nuovo contatto esterno (conosciuto a un evento, ecc.). */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureEnabled();
        $data = $this->validated($request, true);

        $contact = new MemberContact(['owner_id' => $request->user()->id]);
        $this->fill($contact, $data);
        $contact->save();

        return redirect()->to(route('contacts.index') . '#c-' . $contact->id)->with('success', __('contacts.created'));
    }

    public function update(Request $request, MemberContact $contact): RedirectResponse
    {
        $this->ensureEnabled();
        abort_unless($contact->owner_id === $request->user()->id, 404);

        $data = $this->validated($request, $contact->isExternal());
        $this->fill($contact, $data);
        $contact->save();

        return redirect()->to(route('contacts.index') . '#c-' . $contact->id)->with('success', __('contacts.saved'));
    }

    public function destroy(Request $request, MemberContact $contact): RedirectResponse
    {
        $this->ensureEnabled();
        abort_unless($contact->owner_id === $request->user()->id, 404);
        $contact->delete();

        return redirect()->route('contacts.index')->with('success', __('contacts.deleted'));
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function ensureEnabled(): void
    {
        abort_unless(Features::enabled('my_contacts') && Schema::hasTable('member_contacts'), 404);
    }

    private function validated(Request $request, bool $external): array
    {
        return $request->validate([
            'name' => [$external ? 'required' : 'nullable', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'met_at' => ['nullable', 'string', 'max:190'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'tags' => ['nullable', 'string', 'max:300'],
            'remind_at' => ['nullable', 'date'],
            'remind_note' => ['nullable', 'string', 'max:190'],
        ]);
    }

    private function fill(MemberContact $contact, array $data): void
    {
        $tags = collect(explode(',', (string) ($data['tags'] ?? '')))
            ->map(fn ($t) => mb_substr(trim(preg_replace('/\s+/u', ' ', $t)), 0, 40))
            ->filter()
            ->unique(fn ($t) => mb_strtolower($t))
            ->take(self::MAX_TAGS)
            ->values()
            ->all();

        $remindAt = $data['remind_at'] ?? null;
        $changedReminder = (string) optional($contact->remind_at)->toDateString() !== (string) ($remindAt ? \Illuminate\Support\Carbon::parse($remindAt)->toDateString() : '');

        $values = [
            'met_at' => $data['met_at'] ?? null,
            'notes' => $data['notes'] ?? null,
            'tags' => $tags ?: null,
            'remind_at' => $remindAt,
            'remind_note' => $data['remind_note'] ?? null,
        ];
        if ($contact->contact_user_id === null) {
            $values += [
                'name' => $data['name'] ?? $contact->name,
                'company' => $data['company'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
            ];
        }
        $contact->fill($values);
        if ($changedReminder) {
            $contact->reminded_at = null;
        }
    }

    /**
     * Membri con cui l'utente ha avuto a che fare, con la data più recente e il tipo.
     *
     * @return array<int, array{last_at: ?\Illuminate\Support\Carbon, kinds: array<int,string>}>
     */
    private function interactions(int $me): array
    {
        $out = [];
        $add = function ($uid, $at, string $kind) use (&$out, $me): void {
            $uid = (int) $uid;
            if ($uid === $me || $uid === 0) {
                return;
            }
            $at = $at ? \Illuminate\Support\Carbon::parse($at) : null;
            $cur = $out[$uid] ?? ['last_at' => null, 'kinds' => []];
            if ($at && (! $cur['last_at'] || $at->gt($cur['last_at']))) {
                $cur['last_at'] = $at;
            }
            $cur['kinds'][$kind] = true;
            $out[$uid] = $cur;
        };

        DB::table('one_to_one_requests')
            ->where(fn ($q) => $q->where('requester_id', $me)->orWhere('recipient_id', $me))
            ->whereNotIn('status', ['declined', 'expired'])
            ->get(['requester_id', 'recipient_id', 'requested_at', 'updated_at'])
            ->each(fn ($r) => $add((int) $r->requester_id === $me ? $r->recipient_id : $r->requester_id, $r->requested_at ?? $r->updated_at, 'one_to_one'));

        DB::table('conversation_participants as mine')
            ->join('conversation_participants as other', fn ($j) => $j->on('other.conversation_id', '=', 'mine.conversation_id')->where('other.user_id', '!=', $me))
            ->join('conversations as c', 'c.id', '=', 'mine.conversation_id')
            ->where('mine.user_id', $me)
            ->whereExists(fn ($q) => $q->from('messages')->whereColumn('messages.conversation_id', 'c.id'))
            ->get(['other.user_id', 'c.updated_at'])
            ->each(fn ($r) => $add($r->user_id, $r->updated_at, 'message'));

        if (Schema::hasTable('member_matches')) {
            DB::table('member_matches')->where('user_id', $me)
                ->whereIn('status', ['contacted', 'met', 'completed', 'accepted'])
                ->get(['matched_user_id', 'updated_at'])
                ->each(fn ($r) => $add($r->matched_user_id, $r->updated_at, 'match'));
        }

        if (Schema::hasTable('referrals')) {
            DB::table('referrals')
                ->where(fn ($q) => $q->where('sender_id', $me)->orWhere('recipient_id', $me))
                ->get(['sender_id', 'recipient_id', 'created_at'])
                ->each(fn ($r) => $add((int) $r->sender_id === $me ? $r->recipient_id : $r->sender_id, $r->created_at, 'referral'));
        }

        foreach ($out as $uid => $v) {
            $out[$uid]['kinds'] = array_keys($v['kinds']);
        }

        return $out;
    }

    private function row(?MemberContact $c, ?User $u, ?array $interaction): object
    {
        $profile = $u?->memberProfile;

        return (object) [
            'id' => $c?->id,
            'user_id' => $u?->id,
            'external' => $c?->isExternal() ?? false,
            'name' => $u?->name ?? (string) $c?->name,
            'company' => $u ? $profile?->company_name : $c?->company,
            'profession' => $profile?->professions->first()?->name ?? $profile?->profession_other,
            'avatar' => $profile?->displayImageUrl() ?: null,
            'email' => $u ? null : $c?->email,
            'phone' => $u ? ($profile?->show_phone ? $profile?->phone : null) : $c?->phone,
            'profile_url' => $u?->memberOnepage?->slug ? route('members.show', $u->memberOnepage->slug) : null,
            'met_at' => $c?->met_at,
            'notes' => $c?->notes,
            'tags' => $c?->tags ?? [],
            'remind_at' => $c?->remind_at,
            'remind_note' => $c?->remind_note,
            'last_at' => $interaction['last_at'] ?? null,
            'kinds' => $interaction['kinds'] ?? [],
            'anchor' => $u ? 'u-' . $u->id : 'c-' . $c?->id,
        ];
    }

    /** Eventi recenti a cui l'utente era iscritto: suggerimenti per "conosciuto a". */
    private function recentEvents(int $me): array
    {
        return DB::table('event_registrations as r')
            ->join('events as e', 'e.id', '=', 'r.event_id')
            ->where('r.user_id', $me)
            ->whereBetween('e.starts_at', [now()->subDays(90), now()->addDay()])
            ->orderByDesc('e.starts_at')
            ->limit(8)
            ->pluck('e.title')
            ->all();
    }
}

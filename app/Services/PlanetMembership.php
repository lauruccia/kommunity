<?php

namespace App\Services;

use App\Enums\MemberProfileStatus;
use App\Mail\MembershipApprovedMail;
use App\Mail\MembershipRejectedMail;
use App\Models\Chapter;
use App\Models\ChapterJoinRequest;
use App\Models\MemberProfile;
use App\Models\MembershipApplication;
use App\Models\PlanetLog;
use App\Models\PlanetRole;
use App\Models\User;
use App\Notifications\PlanetJoinDecisionNotification;
use App\Notifications\PlanetJoinRequestNotification;
use App\Notifications\PlanetNewMemberNotification;
use App\Notifications\PlanetNoticeNotification;
use App\Support\PlanetAccess;
use App\Support\PlanetLeaders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Ingresso e uscita dai Pianeti.
 *
 * Regola del limite: chi arriva quando il Pianeta è al completo non viene mai
 * respinto. L'account si crea, la richiesta resta in lista d'attesa e decide
 * l'admin o il leader (che può accettare anche oltre il limite).
 */
class PlanetMembership
{
    public const OPEN = ['pending', 'waitlist'];

    /**
     * Iscrive l'utente al Pianeta, oppure lo mette in lista d'attesa se è al completo.
     *
     * @param  bool  $force  true quando chi può decidere ha già deciso (es. invito diretto del leader)
     * @param  bool  $inviterTold  true se chi ha invitato riceve già l'email "ha accettato il tuo invito"
     * @return bool true se è entrato
     */
    public function join(User $user, Chapter $chapter, ?User $invitedBy = null, bool $force = false, bool $inviterTold = false): bool
    {
        [$entered, $request, $new] = DB::transaction(function () use ($user, $chapter, $invitedBy, $force): array {
            // Blocca la riga: due iscrizioni nello stesso istante non superano il limite
            $chapter = Chapter::query()->lockForUpdate()->findOrFail($chapter->id);

            // Un posto libero spetta a chi è già in lista d'attesa: chi arriva dopo si mette in fila
            if (! $force && $this->seatsLeft($chapter, $user) === 0 && ! $chapter->hasActiveMember($user->id)) {
                $reason = $chapter->isFull() ? 'planet_admin.reason_full' : 'planet_admin.reason_queue';
                $request = $this->queue($user, $chapter, __($reason, [], 'it'), $invitedBy);

                return [false, $request, false];
            }

            return [true, null, $this->place($user, $chapter->id)];
        });

        if ($request) {
            $this->notifyDeciders($request);
        }
        if ($new) {
            $this->announceNewMember($user, $chapter->id, $inviterTold ? $invitedBy : null);
        }

        return $entered;
    }

    /** Chi aspetta di entrare, in ordine di arrivo (esclude chi è già membro e va solo confermato). */
    public function waitingList(Chapter $chapter): Builder
    {
        return ChapterJoinRequest::query()
            ->where('chapter_id', $chapter->id)->whereIn('status', self::OPEN)
            ->whereNotIn('user_id', DB::table('chapter_members')->where('chapter_id', $chapter->id)->where('status', 'active')->select('user_id'))
            ->orderBy('waitlist_position')->orderBy('id');
    }

    /** Posti ancora assegnabili a chi arriva ora, tolti quelli di chi è in attesa. NULL = nessun limite. */
    public function seatsLeft(Chapter $chapter, ?User $except = null): ?int
    {
        if ($chapter->max_members === null) {
            return null;
        }

        $waiting = $this->waitingList($chapter)->when($except, fn ($q) => $q->where('user_id', '!=', $except->id))->count();

        return max(0, $chapter->max_members - $chapter->activeMembers()->count() - $waiting);
    }

    /**
     * Un membro ha scelto una professione già al completo: resta nel Pianeta e
     * il leader (o l'admin) decide se confermarlo.
     */
    public function reviewProfession(MemberProfile $profile): void
    {
        $chapter = $profile->active_chapter_id ? Chapter::query()->find($profile->active_chapter_id) : null;

        if (! $chapter?->enforce_profession_limit || ! $profile->profession_id || ! $profile->user) {
            return;
        }

        $others = MemberProfile::query()
            ->where('active_chapter_id', $chapter->id)
            ->where('profession_id', $profile->profession_id)
            ->whereKeyNot($profile->id)
            ->count();

        if ($others < $chapter->max_members_per_profession) {
            return;
        }

        $this->notifyDeciders($this->queue($profile->user, $chapter, __('planet_admin.reason_profession', [
            'profession' => $profile->profession?->name,
            'max' => $chapter->max_members_per_profession,
        ], 'it')));
    }

    public function approveRequest(ChapterJoinRequest $request, User $reviewer): bool
    {
        if (! in_array($request->status, self::OPEN, true) || ! $request->user) {
            return false;
        }

        $new = DB::transaction(function () use ($request, $reviewer): bool {
            $new = $this->place($request->user, $request->chapter_id);
            $request->update([
                'status' => 'accepted',
                'waitlist_position' => null,
                'admin_override' => true,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'proposed_chapter_id' => null,
            ]);
            PlanetLog::record($request->chapter_id, 'accepted', $reviewer, $request->user);

            return $new;
        });

        $this->notify($request->user, new PlanetJoinDecisionNotification($request->chapter, true));
        if ($new) {
            $this->announceNewMember($request->user, $request->chapter_id, $reviewer);
        }

        return true;
    }

    public function rejectRequest(ChapterJoinRequest $request, User $reviewer, ?string $reason = null): bool
    {
        if (! in_array($request->status, self::OPEN, true)) {
            return false;
        }

        $wasMember = $request->user && $request->chapter->hasActiveMember($request->user_id);

        DB::transaction(function () use ($request, $reviewer, $reason): void {
            // Professione oltre il limite: la persona era già dentro
            if ($request->user) {
                $this->detach($request->user, $request->chapter_id);
            }
            $request->update([
                'status' => 'rejected',
                'waitlist_position' => null,
                'rejection_reason' => $reason,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'proposed_chapter_id' => null,
            ]);
            PlanetLog::record($request->chapter_id, 'rejected', $reviewer, $request->user, $reason);
        });

        if ($request->user) {
            $this->notify($request->user, new PlanetJoinDecisionNotification($request->chapter, false, $reason));
        }
        if ($wasMember) {
            app(PlanetReminders::class)->freeSeats($request->chapter);
        }

        return true;
    }

    /** Toglie un membro dal Pianeta e lo avvisa. L'account resta. */
    public function remove(User $user, Chapter $chapter, User $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($user, $chapter, $by, $reason): void {
            $this->detach($user, $chapter->id);
            ChapterJoinRequest::query()->updateOrCreate(
                ['chapter_id' => $chapter->id, 'user_id' => $user->id],
                [
                    'status' => 'rejected',
                    'waitlist_position' => null,
                    'rejection_reason' => $reason ?: __('planet_admin.reason_removed', [], 'it'),
                    'reviewed_by_user_id' => $by->id,
                    'reviewed_at' => now(),
                    'proposed_chapter_id' => null,
                ]
            );
            PlanetLog::record($chapter->id, 'removed', $by, $user, $reason);
        });

        $this->notify($user, new PlanetNoticeNotification('removed', ['planet' => $chapter->name], route('dashboard'), $reason));
        app(PlanetReminders::class)->freeSeats($chapter);
    }

    // ── Altro Pianeta a chi è in attesa ──────────────────────────────────────

    /** Pianeti con posti liberi da proporre a chi aspetta. */
    public function proposable(Chapter $from, bool $inviteOnlyToo = false): Collection
    {
        return Chapter::query()->where('is_active', true)->whereKeyNot($from->id)
            ->when(! $inviteOnlyToo, fn ($q) => $q->where('is_invite_only', false))
            ->orderBy('name')->get()
            ->filter(fn (Chapter $c) => $this->seatsLeft($c) !== 0)->values();
    }

    public function propose(ChapterJoinRequest $request, Chapter $to, User $by): void
    {
        $request->newQuery()->whereKey($request->id)->toBase()->update(['proposed_chapter_id' => $to->id]);
        PlanetLog::record($request->chapter_id, 'proposed', $by, $request->user, $to->name);
        $this->notify($request->user, new PlanetNoticeNotification(
            'proposal', ['planet' => $request->chapter->name, 'other' => $to->name], route('dashboard')
        ));
    }

    /**
     * Risposta di chi è in attesa alla proposta.
     *
     * @return bool true se è entrato nel Pianeta proposto; altrimenti resta in attesa dove era
     */
    public function answerProposal(ChapterJoinRequest $request, bool $accept): bool
    {
        $to = $request->proposedChapter;
        $new = false;

        $entered = DB::transaction(function () use ($request, $accept, $to, &$new): bool {
            $to = $to ? Chapter::query()->lockForUpdate()->find($to->id) : null;
            $request->newQuery()->whereKey($request->id)->toBase()->update(['proposed_chapter_id' => null]);

            if (! $accept || ! $to?->is_active || $this->seatsLeft($to, $request->user) === 0) {
                return false;
            }

            $new = $this->place($request->user, $to->id);
            $request->update(['status' => 'moved', 'waitlist_position' => null, 'proposed_chapter_id' => null]);
            PlanetLog::record($request->chapter_id, 'moved', null, $request->user, $to->name);

            return true;
        });

        if ($new) {
            $this->announceNewMember($request->user, $to->id);
        }

        return $entered;
    }

    // ── Ruoli dei collaboratori ──────────────────────────────────────────────

    public function setRole(User $user, Chapter $chapter, ?PlanetRole $role, User $by): void
    {
        $current = $user->planetRole($chapter->id);
        if ($current?->id === $role?->id) {
            return;
        }

        $row = DB::table('chapter_member_roles')->where('chapter_id', $chapter->id)->where('user_id', $user->id);
        match (true) {
            $role === null => $row->delete(),
            $current !== null => $row->update(['role_id' => $role->id, 'updated_at' => now()]),
            default => DB::table('chapter_member_roles')->insert([
                'chapter_id' => $chapter->id, 'user_id' => $user->id, 'role_id' => $role->id,
                'created_at' => now(), 'updated_at' => now(),
            ]),
        };
        PlanetAccess::forget($user->id);

        $kind = $role ? 'role_given' : 'role_removed';
        $name = ($role ?? $current)->name;
        PlanetLog::record($chapter->id, $kind, $by, $user, $name);
        $this->notify($user, new PlanetNoticeNotification(
            $kind,
            ['planet' => $chapter->name, 'role' => $name],
            $role && PlanetAccess::chapterIds($user) !== [] ? route('planet-admin.show', $chapter->id) : route('dashboard')
        ));
    }

    /** Pianeta in cui l'utente aspetta di entrare, se non è già in nessun Pianeta. */
    public function waitingFor(User $user): ?ChapterJoinRequest
    {
        if ($user->planets()->exists()) {
            return null;
        }

        return ChapterJoinRequest::query()->with(['chapter', 'proposedChapter'])->whereHas('chapter')
            ->where('user_id', $user->id)->whereIn('status', self::OPEN)
            ->latest('id')->first();
    }

    /**
     * In attesa, rifiutato o rimosso e senza alcun Pianeta: non deve vedere
     * l'elenco dei membri (senza Pianeta attivo la directory li mostrerebbe tutti).
     */
    public function isLeftOut(User $user): bool
    {
        return ! $user->planets()->exists()
            && ChapterJoinRequest::query()->where('user_id', $user->id)
                ->whereIn('status', [...self::OPEN, 'rejected'])->exists();
    }

    // ── Candidature (persone non ancora registrate) ──────────────────────────

    /**
     * Crea l'account, lo iscrive al Pianeta e invia il link "imposta password".
     *
     * @return string approved | approved_no_mail | already_reviewed | email_exists
     */
    public function approveApplication(MembershipApplication $application, int $chapterId, User $reviewer): string
    {
        if ($application->status !== MembershipApplication::STATUS_PENDING) {
            return 'already_reviewed';
        }

        if (User::query()->where('email', $application->email)->exists()) {
            return 'email_exists';
        }

        $user = DB::transaction(function () use ($application, $chapterId, $reviewer): User {
            // 1. Crea l'utente (password casuale: la imposterà via email)
            $user = User::create([
                'name'               => $application->name,
                'email'              => $application->email,
                'password'           => Str::password(40),
                'invited_by_user_id' => $application->presenter_user_id,
                'invited_by_name'    => $application->presenter?->name ?? $application->referrer_name,
                'locale'             => $application->mailLocale(),
            ]);

            // Email verificata: l'ammissione è passata dal vaglio di admin o leader e
            // il link "imposta password" viene spedito proprio a questa email.
            $user->forceFill(['email_verified_at' => now()])->saveQuietly();

            // Statuto accettato con la candidatura: vale per l'account appena creato
            if ($application->statute_accepted_at) {
                $user->forceFill([
                    'statute_accepted_at' => $application->statute_accepted_at,
                    'statute_version_id'  => $application->statute_version_id,
                ])->saveQuietly();
            }

            $user->assignRole(Role::findOrCreate('membro'));

            // 2. Profilo creato da UserObserver: completa i dati raccolti
            $user->memberProfile()->first()?->updateWithAdminOverride([
                'phone'            => $application->phone,
                'profession_other' => $application->profession,
                // Ammesso e con email verificata: attivo da subito, oppure appena attiva l'abbonamento.
            ] + (app(Activation::class)->needed($user) ? [] : [
                'is_active'        => true,
                'status'           => MemberProfileStatus::Active,
            ]));

            // 3. Iscrizione al Pianeta
            $this->place($user, $chapterId);

            // 4. Aggiorna la candidatura
            $application->update([
                'status'              => MembershipApplication::STATUS_APPROVED,
                'chapter_id'          => $chapterId,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at'         => now(),
                'created_user_id'     => $user->id,
            ]);
            PlanetLog::record($chapterId, 'application_accepted', $reviewer, $user);

            return $user;
        });

        $this->announceNewMember($user, $chapterId, $reviewer);

        // 5. Email di benvenuto (fuori transazione)
        try {
            $url = route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);
            Mail::to($user->email)->send((new MembershipApprovedMail($application->fresh(['chapter']), $user, $url))
                ->locale($application->mailLocale()));
        } catch (\Throwable $e) {
            Log::warning('Email benvenuto candidatura non inviata: ' . $e->getMessage(), ['application_id' => $application->id]);

            return 'approved_no_mail';
        }

        return 'approved';
    }

    public function rejectApplication(
        MembershipApplication $application,
        User $reviewer,
        ?string $reason = null,
        bool $sendEmail = true,
        bool $includeReason = false,
    ): bool {
        if ($application->status !== MembershipApplication::STATUS_PENDING) {
            return false;
        }

        $application->update([
            'status'              => MembershipApplication::STATUS_REJECTED,
            'rejection_reason'    => $reason,
            'reviewed_by_user_id' => $reviewer->id,
            'reviewed_at'         => now(),
        ]);

        if ($application->chapter_id) {
            PlanetLog::record($application->chapter_id, 'application_rejected', $reviewer, note: $reason, name: $application->name);
        }

        if ($sendEmail) {
            try {
                Mail::to($application->email)
                    ->send((new MembershipRejectedMail($application, $includeReason ? $reason : null))
                        ->locale($application->mailLocale()));
            } catch (\Throwable $e) {
                Log::warning('Email rifiuto candidatura non inviata: ' . $e->getMessage(), ['application_id' => $application->id]);
            }
        }

        return true;
    }

    // ── Interni ──────────────────────────────────────────────────────────────

    /** @return bool true se prima non era un membro attivo del Pianeta */
    private function place(User $user, int $chapterId): bool
    {
        $user->memberProfile()->first()?->updateWithAdminOverride(['active_chapter_id' => $chapterId]);
        $user->unsetRelation('memberProfile');

        $member = DB::table('chapter_members')->where('chapter_id', $chapterId)->where('user_id', $user->id);
        if ((clone $member)->exists()) {
            return (clone $member)->where('status', '!=', 'active')
                ->update(['status' => 'active', 'joined_at' => now(), 'updated_at' => now()]) > 0;
        }

        DB::table('chapter_members')->insert([
            'chapter_id' => $chapterId, 'user_id' => $user->id, 'status' => 'active',
            'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return true;
    }

    private function detach(User $user, int $chapterId): void
    {
        foreach (['chapter_members', 'chapter_member_roles'] as $table) {
            DB::table($table)->where('chapter_id', $chapterId)->where('user_id', $user->id)->delete();
        }

        $profile = $user->memberProfile()->first();
        if ($profile && (int) $profile->active_chapter_id === $chapterId) {
            $profile->updateWithAdminOverride(['active_chapter_id' => $user->planets()->value('chapters.id')]);
        }
        $user->unsetRelation('memberProfile');
    }

    private function queue(User $user, Chapter $chapter, string $message, ?User $invitedBy = null): ChapterJoinRequest
    {
        // Chi era già in fila non perde il posto
        $position = ChapterJoinRequest::query()->where('chapter_id', $chapter->id)->where('user_id', $user->id)
            ->whereIn('status', self::OPEN)->value('waitlist_position');

        return ChapterJoinRequest::query()->updateOrCreate(
            ['chapter_id' => $chapter->id, 'user_id' => $user->id],
            [
                'status' => 'waitlist',
                'waitlist_position' => $position ?? $chapter->nextWaitlistPosition(),
                'waitlist_notified_at' => null,
                'reminded_at' => null,
                'escalated_at' => null,
                'proposed_chapter_id' => null,
                'message' => $message,
                'invited_by_user_id' => $invitedBy?->id,
                'admin_override' => false,
                'reviewed_by_user_id' => null,
                'reviewed_at' => null,
                'rejection_reason' => null,
            ]
        );
    }

    private function notifyDeciders(ChapterJoinRequest $request): void
    {
        PlanetAccess::usersWith($request->chapter_id, PlanetAccess::APPROVE, withAdmins: true)
            ->reject(fn (User $u) => $u->id === $request->user_id)
            ->each(fn (User $u) => $this->notify($u, new PlanetJoinRequestNotification($request)));
    }

    /**
     * Avvisa i leader che una persona è entrata nel loro Pianeta.
     *
     * @param  User|null  $alreadyKnows  chi lo sa già: ha accettato la richiesta o ha ricevuto l'email sull'invito
     */
    public function announceNewMember(User $member, int $chapterId, ?User $alreadyKnows = null): void
    {
        $chapter = Chapter::query()->find($chapterId);
        if (! $chapter) {
            return;
        }

        PlanetLeaders::usersOf($chapter)
            ->reject(fn (User $u) => in_array($u->id, [$member->id, $alreadyKnows?->id], true))
            ->each(fn (User $u) => $this->notify($u, new PlanetNewMemberNotification($chapter, $member)));
    }

    /** Un avviso non inviato non deve mai bloccare l'iscrizione o la decisione. */
    public function notify(User $user, Notification $notification): void
    {
        try {
            $user->notify($notification->locale($user->locale ?: config('app.locale')));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}

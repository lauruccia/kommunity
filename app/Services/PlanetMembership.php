<?php

namespace App\Services;

use App\Mail\MembershipApprovedMail;
use App\Mail\MembershipRejectedMail;
use App\Models\Chapter;
use App\Models\ChapterJoinRequest;
use App\Models\MemberProfile;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Notifications\PlanetJoinDecisionNotification;
use App\Notifications\PlanetJoinRequestNotification;
use App\Support\PlanetAccess;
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
     * @return bool true se è entrato
     */
    public function join(User $user, Chapter $chapter, ?User $invitedBy = null, bool $force = false): bool
    {
        [$entered, $request] = DB::transaction(function () use ($user, $chapter, $invitedBy, $force): array {
            // Blocca la riga: due iscrizioni nello stesso istante non superano il limite
            $chapter = Chapter::query()->lockForUpdate()->findOrFail($chapter->id);

            if (! $force && $chapter->isFull() && ! $chapter->hasActiveMember($user->id)) {
                $request = $this->queue($user, $chapter, __('planet_admin.reason_full', [], 'it'), $invitedBy);

                return [false, $request];
            }

            $this->place($user, $chapter->id);

            return [true, null];
        });

        if ($request) {
            $this->notifyDeciders($request);
        }

        return $entered;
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

        DB::transaction(function () use ($request, $reviewer): void {
            $this->place($request->user, $request->chapter_id);
            $request->update([
                'status' => 'accepted',
                'waitlist_position' => null,
                'admin_override' => true,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
            ]);
        });

        $this->notify($request->user, new PlanetJoinDecisionNotification($request->chapter, true));

        return true;
    }

    public function rejectRequest(ChapterJoinRequest $request, User $reviewer, ?string $reason = null): bool
    {
        if (! in_array($request->status, self::OPEN, true)) {
            return false;
        }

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
            ]);
        });

        if ($request->user) {
            $this->notify($request->user, new PlanetJoinDecisionNotification($request->chapter, false, $reason));
        }

        return true;
    }

    /** Toglie un membro dal Pianeta. L'account resta. */
    public function remove(User $user, Chapter $chapter, User $by): void
    {
        DB::transaction(function () use ($user, $chapter, $by): void {
            $this->detach($user, $chapter->id);
            ChapterJoinRequest::query()->updateOrCreate(
                ['chapter_id' => $chapter->id, 'user_id' => $user->id],
                [
                    'status' => 'rejected',
                    'waitlist_position' => null,
                    'rejection_reason' => __('planet_admin.reason_removed', [], 'it'),
                    'reviewed_by_user_id' => $by->id,
                    'reviewed_at' => now(),
                ]
            );
        });
    }

    /** Pianeta in cui l'utente aspetta di entrare, se non è già in nessun Pianeta. */
    public function waitingFor(User $user): ?Chapter
    {
        if ($user->planets()->exists()) {
            return null;
        }

        return ChapterJoinRequest::query()->with('chapter')
            ->where('user_id', $user->id)->whereIn('status', self::OPEN)
            ->latest('id')->first()?->chapter;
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
            ]);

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

            return $user;
        });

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

    private function place(User $user, int $chapterId): void
    {
        $user->memberProfile()->first()?->updateWithAdminOverride(['active_chapter_id' => $chapterId]);
        $user->unsetRelation('memberProfile');

        $member = DB::table('chapter_members')->where('chapter_id', $chapterId)->where('user_id', $user->id);
        if ((clone $member)->exists()) {
            (clone $member)->where('status', '!=', 'active')
                ->update(['status' => 'active', 'joined_at' => now(), 'updated_at' => now()]);

            return;
        }

        DB::table('chapter_members')->insert([
            'chapter_id' => $chapterId, 'user_id' => $user->id, 'status' => 'active',
            'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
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
        return ChapterJoinRequest::query()->updateOrCreate(
            ['chapter_id' => $chapter->id, 'user_id' => $user->id],
            [
                'status' => 'waitlist',
                'waitlist_position' => $chapter->nextWaitlistPosition(),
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

    /** Un avviso non inviato non deve mai bloccare l'iscrizione o la decisione. */
    private function notify(User $user, object $notification): void
    {
        try {
            $user->notify($notification);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}

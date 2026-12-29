<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\InvitationAcceptedMail;
use App\Models\Chapter;
use App\Models\ChapterInvitation;
use App\Models\MemberProfile;
use App\Models\User;
use App\Services\Activation;
use App\Services\DiscountCodes;
use App\Services\Features;
use App\Services\KMatch\GiftGuests;
use App\Services\KMatch\GiftMeetings;
use App\Services\PlanetMembership;
use App\Services\Statute;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View|RedirectResponse
    {
        $referralCode = request()->query('ref');

        if (is_string($referralCode) && $referralCode !== '') {
            session(['registration_referral_code' => $referralCode]);
        } else {
            session()->forget('registration_referral_code');
            $referralCode = null;
        }

        $inviter = User::query()->where('referral_code', $referralCode)->first();

        // "Regala un incontro": l'invito per email vale da solo, finché il link non scade
        $gift = Features::isOn(GiftMeetings::FLAG) ? GiftGuests::find(request()->query('regalo')) : null;
        session(['gift_meeting_token' => $gift?->token]);
        if ($gift && ! $gift->isOldVersion()) {
            if (! $gift->isOpen()) {
                return Redirect::route('gift-guest.show', $gift->token);
            }
            $inviter = $gift->user;
            $inviter->ensureReferralCode();
        } else {
            $gift = null;
        }

        // Recupera il contesto invito-pianeta se presente in sessione
        $invitationPlanet = session('invitation_planet');
        $invitationBy     = session('invitation_by');

        // Se c'è un token pianeta in sessione e nessun nome invitante, usa quello del pianeta
        $chapterInvitation = null;
        if (session()->has('chapter_invitation_token')) {
            $chapterInvitation = ChapterInvitation::with(['chapter', 'invitedBy'])
                ->where('token', session('chapter_invitation_token'))
                ->where('status', 'pending')
                ->first();

            if ($chapterInvitation && ! $chapterInvitation->isValid()) {
                $chapterInvitation = null;
            }
        }

        if (! $chapterInvitation && ! $inviter) {
            return Redirect::route('login')
                ->with('error', 'La registrazione e disponibile solo tramite invito.');
        }

        // Il parametro ?planet=slug è supportato per gli utenti multi-pianeta,
        // ma viene accettato SOLO se l'invitante (ref) appartiene effettivamente a quel pianeta.
        // Se il pianeta non esiste o l'invitante non ne è membro → errore esplicito, non silenzioso.
        $referralPlanetName = null;
        try {
            $planetSlug = request()->query('planet');

            if (is_string($planetSlug) && $planetSlug !== '') {
                if (! $inviter) {
                    // Parametro planet senza invitante valido: link malformato
                    session()->forget('referral_planet_slug');
                    return Redirect::route('login')
                        ->with('error', 'Il link di invito non è valido. Chiedi un nuovo link a chi ti ha invitato.');
                }

                // Verifica che il pianeta esista E che l'invitante ne sia membro attivo
                $planetRow = \DB::table('chapter_members')
                    ->join('chapters', 'chapters.id', '=', 'chapter_members.chapter_id')
                    ->where('chapters.slug', $planetSlug)
                    ->where('chapter_members.user_id', $inviter->id)
                    ->where('chapter_members.status', 'active')
                    ->select('chapters.id', 'chapters.name')
                    ->first();

                if ($planetRow) {
                    session(['referral_planet_slug' => $planetSlug]);
                    $referralPlanetName = $planetRow->name;
                } else {
                    // Pianeta inesistente o invitante non membro: blocca con messaggio chiaro
                    session()->forget('referral_planet_slug');
                    return Redirect::route('login')
                        ->with('error', 'Il Pianeta specificato nel link non esiste o chi ti ha invitato non ne fa parte. Chiedi un link aggiornato.');
                }
            } else {
                session()->forget('referral_planet_slug');
            }
        } catch (\Throwable) {
            session()->forget('referral_planet_slug');
            return Redirect::route('login')
                ->with('error', 'Il link di invito non è valido. Chiedi un nuovo link a chi ti ha invitato.');
        }

        return view('auth.register', [
            'referralCode'      => $inviter?->referral_code,
            'invitedByName'     => $inviter?->name ?? ($chapterInvitation?->invitedBy?->name),
            'invitationPlanet'  => $chapterInvitation?->chapter?->name ?? $invitationPlanet ?? $referralPlanetName,
            'chapterInvitation' => $chapterInvitation,
            'gift'              => $gift,
            // Il campo compare solo se c'è un abbonamento annuale da scontare
            'askDiscountCode'   => app(Activation::class)->yearly() !== null,
            'discountCode'      => app(DiscountCodes::class)->find(session('discount_code')),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $chapterToken = $request->session()->get('chapter_invitation_token');
        $validChapterInvitation = null;

        if ($chapterToken) {
            $validChapterInvitation = ChapterInvitation::query()
                ->where('token', $chapterToken)
                ->where('status', 'pending')
                ->first();

            if ($validChapterInvitation && ! $validChapterInvitation->isValid()) {
                $validChapterInvitation = null;
            }
        }

        $statutePage = Statute::page();

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\s-]{6,30}$/'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'invited_by_name' => ['required', 'string', 'max:255', 'regex:/^\S+\s+\S+.*$/'],
            'discount_code' => ['nullable', 'string', 'max:60', function (string $field, mixed $value, \Closure $fail): void {
                if (! app(DiscountCodes::class)->find($value)) {
                    $fail(__('subscription.register_code_invalid'));
                }
            }],
            'referral_code' => ['nullable', 'string', 'exists:users,referral_code'],
            ...Statute::rules($statutePage),
        ], [
            ...Statute::messages(),
            'phone.required' => 'Il numero di telefono e obbligatorio.',
            'phone.regex' => 'Inserisci un numero di telefono valido.',
            'invited_by_name.required' => 'Il campo Invitato da e obbligatorio.',
            'invited_by_name.regex' => 'Inserisci nome e cognome della persona che ti ha invitato.',
        ]);

        // Dal link di "Regala un incontro" ci si iscrive solo con l'indirizzo che ha ricevuto l'invito
        $gift = Features::isOn(GiftMeetings::FLAG) ? GiftGuests::find($request->session()->get('gift_meeting_token')) : null;
        if ($gift && ! $gift->isOldVersion()) {
            if (! $gift->isOpen()) {
                return redirect()->route('gift-guest.show', $gift->token);
            }
            if ($request->string('email')->toString() !== $gift->guest_email) {
                throw ValidationException::withMessages(['email' => __('gift_guest.register_email_error')]);
            }
        }

        $inviter = null;

        if ($request->filled('referral_code')) {
            $inviter = User::query()
                ->where('referral_code', $request->string('referral_code')->toString())
                ->first();
        }

        if (! $validChapterInvitation && ! $inviter) {
            throw ValidationException::withMessages([
                'invited_by_name' => 'Per registrarti devi usare un link di invito valido.',
            ]);
        }

        // Prima di creare l'utente: vuoto se lo Statuto non è pubblicato
        $statuteAcceptance = Statute::acceptance($statutePage);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'invited_by_user_id' => $inviter?->id,
            'invited_by_name' => $inviter?->name ?? $request->string('invited_by_name')->toString(),
        ]);

        if ($statuteAcceptance) {
            $user->forceFill($statuteAcceptance)->saveQuietly();
        }

        $user->assignRole(Role::findOrCreate('membro'));
        $user->memberProfile()->update([
            'phone' => $request->string('phone')->toString(),
        ]);

        // ── Gestione invito pianeta ───────────────────────────────────────────
        if (! $chapterToken && $inviter) {
            $inviterPlanetId = null;

            // Usa il pianeta dalla sessione SOLO se l'invitante ne è membro attivo.
            // Questo impedisce di modificare ?planet= nel link per iscriversi a un
            // pianeta arbitrario: il controllo avviene sia in create() che qui in store().
            $referralPlanetSlug = $request->session()->get('referral_planet_slug');
            if ($referralPlanetSlug) {
                $inviterPlanetId = DB::table('chapter_members')
                    ->join('chapters', 'chapters.id', '=', 'chapter_members.chapter_id')
                    ->where('chapters.slug', $referralPlanetSlug)
                    ->where('chapter_members.user_id', $inviter->id)
                    ->where('chapter_members.status', 'active')
                    ->value('chapter_members.chapter_id');
            }

            // Fallback: pianeta attivo dell'invitante
            if (! $inviterPlanetId) {
                $inviterPlanetId = $inviter->activePlanetId()
                    ?? $inviter->planets()->value('chapters.id');
            }

            if ($inviterPlanetId) {
                // Pianeta al completo: l'account si crea comunque, la richiesta va in lista d'attesa
                app(PlanetMembership::class)->join($user, Chapter::query()->findOrFail($inviterPlanetId), $inviter);
            }

            $request->session()->forget('referral_planet_slug');
        }

        $request->session()->forget('gift_meeting_token');
        if ($gift && $gift->user_id === $inviter?->id) {
            // Non deve mai bloccare una registrazione
            rescue(fn () => app(GiftGuests::class)->joined($gift, $user));
        }

        // Codice sconto: applicato subito. Quello gratuito attiva l'abbonamento, gli altri fissano il prezzo.
        $request->session()->forget('discount_code');
        if ($code = app(DiscountCodes::class)->find($request->input('discount_code'))) {
            rescue(fn () => app(Activation::class)->applyCode($user, $code));
        }

        event(new Registered($user));

        Auth::login($user);

        $request->session()->forget('registration_referral_code');

        if ($chapterToken) {
            $invitation = ChapterInvitation::with(['chapter', 'invitedBy'])
                ->where('token', $chapterToken)
                ->where('status', 'pending')
                ->first();

            if ($invitation && $invitation->isValid()) {
                try {
                    $entered = $invitation->accept($user);

                    // Notifica email al leader/invitante
                    if ($entered && $invitation->invitedBy && $invitation->invitedBy->email) {
                        Mail::to($invitation->invitedBy->email)
                            ->send(new InvitationAcceptedMail($invitation, $user));
                    }
                } catch (\Throwable) {
                    // Non bloccare la registrazione se qualcosa va storto
                }
            }

            $request->session()->forget('chapter_invitation_token');
        }

        return redirect(route('dashboard', absolute: false));
    }
}

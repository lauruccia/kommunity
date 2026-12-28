<?php

namespace App\Http\Controllers;

use App\Mail\MembershipApplicationReceivedMail;
use App\Models\Chapter;
use App\Models\EventGuest;
use App\Models\MemberOnepage;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Notifications\NewMembershipApplicationNotification;
use App\Services\FormSpamGuard;
use App\Services\Statute;
use App\Support\PlanetAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Candidature di ammissione a Kommunity (rotta pubblica, nessuna auth).
 *
 * Tre punti di ingresso, stessa rotta POST:
 *   - card di un membro  → campo hidden card_slug: il pianeta proposto è
 *     quello attivo del proprietario della card, che risulta "presentatore"
 *   - ospite di un evento → campo hidden guest_token: presenta chi l'ha invitato
 *   - homepage           → nessun card_slug: il pianeta proposto è Kosmos
 *
 * L'ammissione resta SEMPRE soggetta ad approvazione admin (Filament:
 * /admin/membership-applications).
 */
class MembershipApplicationController extends Controller
{
    /** Slug del Pianeta di default per le candidature dalla homepage. */
    private const DEFAULT_PLANET_SLUG = 'kosmos';

    /** Testo libero: niente link, HTML o BBCode (tipico dello spam). */
    private const NO_LINKS_REGEX = '/(https?:|www\.|<[a-z\/!]|\[\/?url|\.(ru|xyz|top|click|shop|online|site|icu)\b)/i';

    public function store(Request $request, FormSpamGuard $spamGuard): RedirectResponse
    {
        // ── Anti-spam: honeypot, tempo minimo di compilazione, Turnstile ─────
        $spam = $spamGuard->check($request, 'candidatura');

        if ($spam === 'bot') {
            // Al bot rispondiamo "ok" come se fosse andata a buon fine:
            // così non capisce di essere stato bloccato e non riprova.
            return back()->with('membership_applied', true);
        }

        if ($spam === 'turnstile') {
            return back()
                ->withInput()
                ->withErrors(['captcha' => __('application.v_captcha_failed')]);
        }

        $statutePage = Statute::page();

        $validated = $request->validate([
            // Nome e cognome: solo lettere (anche accentate), spazi, apostrofi, punti e trattini
            'name'           => ['required', 'string', 'max:100', 'regex:/^[\pL\pM\'’.-]+(\s+[\pL\pM\'’.-]+)+$/u', 'not_regex:' . self::NO_LINKS_REGEX],
            'email'          => ['required', 'string', 'lowercase', 'email:rfc', 'max:255'],
            'phone'          => ['required', 'string', 'max:30', 'regex:/^[0-9+().\s-]{6,30}$/', 'regex:/(\d.*){6,}/'],
            'applicant_type' => ['required', 'in:privato,azienda'],
            'vat_number'     => ['nullable', 'string', 'max:20', 'required_if:applicant_type,azienda', 'regex:/^[A-Za-z0-9\s.-]{5,20}$/'],
            'profession'     => ['required', 'string', 'min:2', 'max:150', 'not_regex:' . self::NO_LINKS_REGEX],
            'referrer_name'  => ['nullable', 'string', 'max:100', 'not_regex:' . self::NO_LINKS_REGEX],
            'card_slug'      => ['nullable', 'string', 'max:255'],
            'guest_token'    => ['nullable', 'string', 'max:40'],
            'locale'         => ['nullable', 'string', 'max:5'],
            ...Statute::rules($statutePage),
        ], [
            ...Statute::messages(),
            'name.max'                => __('application.v_name_full'),
            'name.not_regex'          => __('application.v_no_links'),
            'phone.max'               => __('application.v_phone_valid'),
            'vat_number.regex'        => __('application.v_vat_valid'),
            'vat_number.max'          => __('application.v_vat_valid'),
            'profession.min'          => __('application.v_profession_required'),
            'profession.max'          => __('application.v_text_too_long'),
            'profession.not_regex'    => __('application.v_no_links'),
            'referrer_name.max'       => __('application.v_text_too_long'),
            'referrer_name.not_regex' => __('application.v_no_links'),
            'name.required'           => __('application.v_name_required'),
            'name.regex'              => __('application.v_name_valid'),
            'email.required'          => __('application.v_email_required'),
            'email.email'             => __('application.v_email_valid'),
            'phone.required'          => __('application.v_phone_required'),
            'phone.regex'             => __('application.v_phone_valid'),
            'applicant_type.required' => __('application.v_type_required'),
            'applicant_type.in'       => __('application.v_type_required'),
            'vat_number.required_if'  => __('application.v_vat_required'),
            'profession.required'     => __('application.v_profession_required'),
        ]);

        $email = strtolower(trim($validated['email']));

        // ── Già membro? ──────────────────────────────────────────────────────
        if (User::query()->where('email', $email)->exists()) {
            return back()
                ->withInput()
                ->withErrors(['email' => __('application.error_already_member')]);
        }

        // ── Candidatura già in valutazione? ──────────────────────────────────
        $alreadyPending = MembershipApplication::query()
            ->pending()
            ->where('email', $email)
            ->exists();

        if ($alreadyPending) {
            return back()
                ->withInput()
                ->withErrors(['email' => __('application.error_already_pending')]);
        }

        // ── Origine: card membro o homepage ──────────────────────────────────
        $source    = MembershipApplication::SOURCE_HOME;
        $presenter = null;
        $chapter   = null;

        if (filled($validated['card_slug'] ?? null)) {
            $onepage = MemberOnepage::query()
                ->with('user')
                ->where('slug', $validated['card_slug'])
                ->where('is_active', true)
                ->first();

            if ($onepage?->user) {
                $source    = MembershipApplication::SOURCE_CARD;
                $presenter = $onepage->user;
                $chapter   = $presenter->activePlanet();
            }
        }

        // ── Ospite di un evento: lo presenta chi l'ha invitato ───────────────
        $guest = filled($validated['guest_token'] ?? null)
            ? EventGuest::query()->with(['inviter', 'event.chapter'])->where('token', $validated['guest_token'])->first()
            : null;

        if ($guest) {
            $source    = MembershipApplication::SOURCE_EVENT;
            $presenter = $guest->inviter;
            $chapter   = $presenter?->activePlanet() ?? $guest->event->chapter;
        }

        // Fallback (homepage o presentatore senza pianeta): Pianeta Kosmos
        if (! $chapter) {
            $chapter = Chapter::query()
                    ->where('slug', self::DEFAULT_PLANET_SLUG)
                    ->where('is_active', true)
                    ->first()
                ?? Chapter::query()
                    ->where('name', 'like', '%kosmos%')
                    ->where('is_active', true)
                    ->first();
        }

        // Lingua del candidato (per le email): dal form (card multilingua)
        // oppure dal locale corrente dell'app (homepage)
        $locale = $validated['locale'] ?? app()->getLocale();
        if (! in_array($locale, ['it', 'en', 'fr', 'es', 'de', 'ro'], true)) {
            $locale = 'it';
        }

        $application = MembershipApplication::create([
            'source'            => $source,
            'presenter_user_id' => $presenter?->id,
            'chapter_id'        => $chapter?->id,
            'name'              => trim($validated['name']),
            'email'             => $email,
            'phone'             => trim($validated['phone']),
            'applicant_type'    => $validated['applicant_type'],
            'vat_number'        => filled($validated['vat_number'] ?? null) ? trim($validated['vat_number']) : null,
            'profession'        => trim($validated['profession']),
            'referrer_name'     => filled($validated['referrer_name'] ?? null) ? trim($validated['referrer_name']) : null,
            'locale'            => $locale,
            'status'            => MembershipApplication::STATUS_PENDING,
            ...Statute::acceptance($statutePage),
        ]);
        $guest?->update(['membership_application_id' => $application->id]);

        // ── Email di conferma al candidato (mai bloccante) ───────────────────
        try {
            Mail::to($application->email)
                ->send((new MembershipApplicationReceivedMail($application))
                    ->locale($application->mailLocale()));
        } catch (\Throwable $e) {
            Log::warning('Email conferma candidatura non inviata: ' . $e->getMessage(), [
                'application_id' => $application->id,
            ]);
        }

        // ── Notifica admin e leader del Pianeta: email + database + push ──────────────────────
        try {
            $deciders = $application->chapter_id
                ? PlanetAccess::usersWith($application->chapter_id, PlanetAccess::APPROVE, withAdmins: true)
                : User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['super-admin', 'admin-community']))->get();

            foreach ($deciders->filter(fn (User $u) => filled($u->email)) as $decider) {
                $decider->notify(new NewMembershipApplicationNotification($application));
            }
        } catch (\Throwable $e) {
            Log::warning('Notifica admin candidatura non inviata: ' . $e->getMessage(), [
                'application_id' => $application->id,
            ]);
        }

        return back()->with('membership_applied', true);
    }
}

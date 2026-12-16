<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Protezioni anti-spam leggere per i form pubblici (oggi: candidature).
 *
 * Tre controlli, dal più economico al più costoso:
 *   1. honeypot   → campo invisibile `company_website`: se compilato è un bot
 *   2. tempo      → campo `_form_ts` (timestamp cifrato con APP_KEY): se manca,
 *                   è manomesso o il form è stato inviato in meno di
 *                   MIN_SECONDS secondi, è un bot
 *   3. Turnstile  → Cloudflare Turnstile, attivo SOLO se in .env ci sono
 *                   TURNSTILE_SITE_KEY e TURNSTILE_SECRET_KEY
 *
 * I campi si stampano nel form con il componente Blade <x-spam-guard />.
 */
class FormSpamGuard
{
    /** Tempo minimo (secondi) per compilare il form da umano. */
    public const MIN_SECONDS = 4;

    public const HONEYPOT_FIELD  = 'company_website';
    public const TIMESTAMP_FIELD = '_form_ts';
    public const TURNSTILE_FIELD = 'cf-turnstile-response';

    private const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Valore cifrato da mettere nel campo nascosto `_form_ts`. */
    public static function timestampToken(): string
    {
        return Crypt::encryptString((string) time());
    }

    public static function turnstileEnabled(): bool
    {
        return filled(config('services.turnstile.site_key'))
            && filled(config('services.turnstile.secret_key'));
    }

    /**
     * Esito del controllo:
     *   null         → tutto ok
     *   'bot'        → bot sicuro (honeypot o tempo): fingere successo
     *   'turnstile'  → verifica Turnstile fallita: mostrare errore all'utente
     */
    public function check(Request $request, string $form): ?string
    {
        if (filled($request->input(self::HONEYPOT_FIELD))) {
            return $this->reject($request, $form, 'bot', 'honeypot');
        }

        $elapsed = $this->elapsedSeconds($request->input(self::TIMESTAMP_FIELD));
        if ($elapsed === null) {
            return $this->reject($request, $form, 'bot', 'timestamp mancante o non valido');
        }
        if ($elapsed < self::MIN_SECONDS) {
            return $this->reject($request, $form, 'bot', "inviato in {$elapsed}s");
        }

        if (self::turnstileEnabled() && ! $this->turnstilePasses($request)) {
            return $this->reject($request, $form, 'turnstile', 'Turnstile non superato');
        }

        return null;
    }

    private function elapsedSeconds(mixed $token): ?int
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            $issuedAt = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        if ($issuedAt <= 0) {
            return null;
        }

        return time() - $issuedAt;
    }

    private function turnstilePasses(Request $request): bool
    {
        $response = $request->input(self::TURNSTILE_FIELD);
        if (! is_string($response) || $response === '') {
            return false;
        }

        try {
            $result = Http::asForm()
                ->timeout(8)
                ->post(self::TURNSTILE_VERIFY_URL, [
                    'secret'   => config('services.turnstile.secret_key'),
                    'response' => $response,
                    'remoteip' => $request->ip(),
                ]);
        } catch (\Throwable $e) {
            // Cloudflare irraggiungibile: non blocchiamo gli utenti veri,
            // restano attivi honeypot, tempo minimo e limite di invii.
            Log::warning('Turnstile non raggiungibile, controllo saltato: ' . $e->getMessage());

            return true;
        }

        return (bool) $result->json('success', false);
    }

    private function reject(Request $request, string $form, string $result, string $reason): string
    {
        Log::info("Anti-spam [{$form}]: invio bloccato ({$reason})", [
            'ip'    => $request->ip(),
            'email' => $request->input('email'),
            'ua'    => substr((string) $request->userAgent(), 0, 200),
        ]);

        return $result;
    }
}

<?php

namespace App\Services;

use App\Models\Chapter;
use App\Models\SubscriptionDiscountCode;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\PlanetLeaders;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Codici sconto per l'abbonamento annuale.
 *
 * Ogni Pianeta ha un codice al mese per ciascuno sconto, più una serie generale di Kommunity.
 * Nascono da soli la prima volta che qualcuno apre la pagina nel mese (niente cron) e
 * scadono a fine mese. "Cambia codice" ritira quello in uso e ne crea un altro.
 */
class DiscountCodes
{
    public const PERCENTS = [25, 50, 75, 100];

    /** Senza 0/O, 1/I/L: si dettano al telefono senza errori. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /**
     * I codici di questo mese per un Pianeta (null = generali), dal 25% al 100%.
     *
     * @return Collection<int, SubscriptionDiscountCode>
     */
    public function current(?Chapter $chapter, ?User $by = null): Collection
    {
        return $this->currentFor([$chapter], $by)->first();
    }

    /**
     * Come current(), per più Pianeti insieme. Chiavi: id del Pianeta, 0 per i generali.
     *
     * @param  iterable<Chapter|null>  $chapters
     * @return Collection<int, Collection<int, SubscriptionDiscountCode>>
     */
    public function currentFor(iterable $chapters, ?User $by = null): Collection
    {
        $existing = SubscriptionDiscountCode::query()->usable()->withCount('uses')->get()->keyBy('slot');

        return collect($chapters)->mapWithKeys(fn (?Chapter $chapter) => [
            $chapter?->id ?? 0 => collect(self::PERCENTS)->map(
                fn (int $percent) => $existing->get($this->slot($chapter, $percent)) ?? $this->create($chapter, $percent, $by)
            ),
        ]);
    }

    /** Ritira il codice in uso e ne crea uno nuovo, stesso Pianeta e stesso sconto. */
    public function replace(SubscriptionDiscountCode $code, User $by): SubscriptionDiscountCode
    {
        return DB::transaction(function () use ($code, $by) {
            $code->update(['slot' => null]);

            return $this->create($code->chapter, $code->percent, $by);
        });
    }

    /** Il codice scritto dal membro, se vale adesso. */
    public function find(?string $input): ?SubscriptionDiscountCode
    {
        $code = Str::upper(preg_replace('/\s+/u', '', (string) $input));

        return $code === '' ? null : SubscriptionDiscountCode::query()->usable()->where('code', $code)->first();
    }

    /** Messaggio da mandare, con il link che porta all'iscrizione (o all'abbonamento, se si è già iscritti). */
    public function message(SubscriptionDiscountCode $code, User $sender): string
    {
        return __($code->percent === 100 ? 'discount_codes.message_free' : 'discount_codes.message', [
            'percent' => $code->percent,
            'code' => $code->code,
            'date' => $code->expiresAt()->format('d/m/Y'),
            'url' => route('discount-codes.open', ['code' => $code->code, 'da' => $sender->ensureReferralCode()]),
        ]);
    }

    /**
     * Link d'invito per chi apre il codice senza essere iscritto. Invita chi ha mandato il link; se non
     * fa parte del Pianeta del codice (es. un admin) invita un leader, così si entra nel Pianeta giusto.
     */
    public function registerUrl(?SubscriptionDiscountCode $code, ?string $referral): ?string
    {
        $sender = filled($referral) ? User::query()->where('referral_code', $referral)->first() : null;
        $chapter = $code?->chapter;
        if (! $chapter) {
            return $sender ? route('register', ['ref' => $sender->referral_code]) : null;
        }

        $inviter = PlanetLeaders::usersOf($chapter)->prepend($sender)->filter()
            ->first(fn (User $user) => $chapter->hasActiveMember($user->id));
        if ($inviter) {
            return route('register', ['ref' => $inviter->ensureReferralCode(), 'planet' => $chapter->slug]);
        }

        return $sender ? route('register', ['ref' => $sender->referral_code]) : null;
    }

    /** Il codice con cui ci si è iscritti: l'email di conferma si apre spesso in un altro browser. */
    public function remember(User $user, ?string $input): void
    {
        if ($code = $this->find($input)) {
            Cache::put('discount_code.user.' . $user->id, $code->code, $code->expiresAt());
        }
    }

    public function remembered(User $user): ?SubscriptionDiscountCode
    {
        return $this->find(Cache::get('discount_code.user.' . $user->id));
    }

    public static function discounted(float $price, int $percent): float
    {
        return round($price * (100 - $percent) / 100, 2);
    }

    public static function money(float $amount): string
    {
        return number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2, ',', '.') . ' €';
    }

    /** Prezzo annuale da mostrare accanto ai codici: solo se è lo stesso per tutti i piani attivi. */
    public static function yearlyPrice(): ?float
    {
        $prices = SubscriptionPlan::query()->where('is_active', true)->where('price_yearly', '>', 0)
            ->pluck('price_yearly')->map(fn ($price) => (float) $price)->unique();

        return $prices->count() === 1 ? $prices->first() : null;
    }

    private function create(?Chapter $chapter, int $percent, ?User $by): SubscriptionDiscountCode
    {
        // firstOrCreate + slot unico: due persone che aprono la pagina insieme vedono lo stesso codice
        return SubscriptionDiscountCode::query()->firstOrCreate(['slot' => $this->slot($chapter, $percent)], [
            'chapter_id' => $chapter?->id,
            'percent' => $percent,
            'period' => now()->format('Y-m'),
            'code' => $this->newCode($chapter, $percent),
            'created_by' => $by?->id,
        ])->loadCount('uses');
    }

    private function slot(?Chapter $chapter, int $percent): string
    {
        return ($chapter?->id ?? 0) . '|' . $percent . '|' . now()->format('Y-m');
    }

    /** Es. MILANO-50-K7QXR: si riconoscono Pianeta e sconto, la fine non si indovina. */
    private function newCode(?Chapter $chapter, int $percent): string
    {
        $name = preg_replace('/\bpianeta\b/iu', '', (string) $chapter?->name);
        $prefix = substr(preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii($name))), 0, 12) ?: 'KOMMUNITY';

        do {
            $code = $prefix . '-' . $percent . '-' . collect(range(1, 5))
                ->map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)])->implode('');
        } while (SubscriptionDiscountCode::query()->where('code', $code)->exists());

        return $code;
    }
}

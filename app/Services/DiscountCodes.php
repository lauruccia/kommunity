<?php

namespace App\Services;

use App\Models\Chapter;
use App\Models\SubscriptionDiscountCode;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\PlanetLeaders;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Codici sconto per l'abbonamento annuale.
 *
 * Un codice al mese per ciascuno sconto, uguale per tutti i Pianeti: lo vedono admin e leader.
 * Nascono da soli la prima volta che qualcuno apre la pagina nel mese (niente cron) e
 * scadono a fine mese. "Cambia codice" (solo admin) ritira quello in uso e ne crea un altro.
 * I codici con un chapter_id sono quelli per Pianeta del dicembre 2026: valgono fino a scadenza.
 */
class DiscountCodes
{
    public const PERCENTS = [25, 50, 75, 100];

    /** Senza 0/O, 1/I/L: si dettano al telefono senza errori. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** @return Collection<int, SubscriptionDiscountCode> i codici di questo mese, dal 25% al 100% */
    public function current(?User $by = null): Collection
    {
        $existing = SubscriptionDiscountCode::query()->usable()->whereNull('chapter_id')->withCount('uses')->get()->keyBy('slot');

        return collect(self::PERCENTS)->map(fn (int $percent) => $existing->get($this->slot($percent)) ?? $this->create($percent, $by));
    }

    /** Ritira il codice in uso e ne crea uno nuovo con lo stesso sconto. */
    public function replace(SubscriptionDiscountCode $code, User $by): SubscriptionDiscountCode
    {
        return DB::transaction(function () use ($code, $by) {
            $code->update(['slot' => null]);

            return $this->create($code->percent, $by);
        });
    }

    /** Il codice scritto dal membro, se vale adesso. */
    public function find(?string $input): ?SubscriptionDiscountCode
    {
        $code = Str::upper(preg_replace('/\s+/u', '', (string) $input));

        return $code === '' ? null : SubscriptionDiscountCode::query()->usable()->where('code', $code)->first();
    }

    /** Messaggio da mandare: il link iscrive chi non è ancora dentro, nel Pianeta indicato se chi lo manda ne fa parte. */
    public function message(SubscriptionDiscountCode $code, User $sender, ?Chapter $chapter = null): string
    {
        return __($code->percent === 100 ? 'discount_codes.message_free' : 'discount_codes.message', [
            'percent' => $code->percent,
            'code' => $code->code,
            'date' => $code->expiresAt()->format('d/m/Y'),
            'url' => route('discount-codes.open', array_filter(['code' => $code->code, 'da' => $sender->ensureReferralCode(), 'pianeta' => $chapter?->slug])),
        ]);
    }

    /** Link d'invito per chi apre il codice senza essere iscritto. */
    public function registerUrl(?SubscriptionDiscountCode $code, ?string $referral, ?string $planet = null): ?string
    {
        $sender = filled($referral) ? User::query()->where('referral_code', $referral)->first() : null;
        $chapter = $code?->chapter ?? (filled($planet) ? Chapter::query()->where('slug', $planet)->first() : null);

        // Se chi manda il link non fa parte del Pianeta (es. un admin) invita un leader, così si entra in quello giusto
        $inviter = $chapter
            ? PlanetLeaders::usersOf($chapter)->prepend($sender)->filter()->first(fn (User $user) => $chapter->hasActiveMember($user->id))
            : null;

        return match (true) {
            $inviter !== null => route('register', ['ref' => $inviter->ensureReferralCode(), 'planet' => $chapter->slug]),
            $sender !== null => route('register', ['ref' => $sender->referral_code]),
            default => null,
        };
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

    private function create(int $percent, ?User $by): SubscriptionDiscountCode
    {
        // firstOrCreate + slot unico: due persone che aprono la pagina insieme vedono lo stesso codice
        return SubscriptionDiscountCode::query()->firstOrCreate(['slot' => $this->slot($percent)], [
            'percent' => $percent,
            'period' => now()->format('Y-m'),
            'code' => $this->newCode($percent),
            'created_by' => $by?->id,
        ])->loadCount('uses');
    }

    private function slot(int $percent): string
    {
        return '0|' . $percent . '|' . now()->format('Y-m');
    }

    /** Es. K50-7QXR2: si riconosce lo sconto, il resto non si indovina. */
    private function newCode(int $percent): string
    {
        do {
            $code = 'K' . $percent . '-' . collect(range(1, 5))
                ->map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)])->implode('');
        } while (SubscriptionDiscountCode::query()->where('code', $code)->exists());

        return $code;
    }
}

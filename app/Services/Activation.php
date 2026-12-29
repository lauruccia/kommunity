<?php

namespace App\Services;

use App\Enums\MemberProfileStatus;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\MemberSubscription;
use App\Models\SiteSetting;
use App\Models\SubscriptionDiscountCode;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Support\PlanetLeaders;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Attivazione dell'account con l'abbonamento, uguale per chi arriva da un invito e per i candidati accettati.
 *
 * Chi si iscrive dopo la data SINCE usa Kommunity quando ha un abbonamento attivo: lo paga e un admin
 * verifica, oppure inserisce un codice sconto. Il codice gratuito attiva subito, da solo.
 * Senza SINCE l'obbligo è spento per tutti. Chi era iscritto prima ha un anno gratuito già attivo (SQL
 * abbonamento_nuovi_iscritti) e non vede nulla dell'abbonamento, nemmeno dopo, finché un admin non indica OLD_UNTIL.
 */
class Activation
{
    public const SINCE = 'subscription_required_since';
    public const OLD_UNTIL = 'subscription_existing_members_until';
    public const PAYMENT_INFO = 'subscription_payment_info';

    /** Iscritto prima che l'abbonamento diventasse obbligatorio? */
    public function isEarlier(?User $user): bool
    {
        $since = self::date(self::SINCE);

        return $user && $since && (! $user->created_at || $user->created_at->lt($since));
    }

    /** L'utente deve ancora attivarsi? Gli admin mai. */
    public function needed(?User $user): bool
    {
        if (! $user || ! self::date(self::SINCE)) {
            return false;
        }

        if ($this->isEarlier($user)) {
            $until = self::date(self::OLD_UNTIL);
            if (! $until || $until->endOfDay()->isFuture()) {
                return false;
            }
        }

        return ! PlanetLeaders::isAdmin($user) && ! $user->hasActiveSubscription() && $this->yearly() !== null;
    }

    /**
     * Cosa si può comprare: ogni piano attivo, per ogni periodo che ha un prezzo.
     *
     * @return Collection<string, array{plan: SubscriptionPlan, billing: string, price: float}>
     */
    public function options(): Collection
    {
        return SubscriptionPlan::active()->get()->flatMap(function (SubscriptionPlan $plan) {
            $periods = array_filter(['yearly', 'monthly'], fn (string $billing) => $plan->priceFor($billing) > 0) ?: ['yearly'];

            return collect($periods)->mapWithKeys(fn (string $billing) => [
                $plan->id . '-' . $billing => ['plan' => $plan, 'billing' => $billing, 'price' => $plan->priceFor($billing)],
            ]);
        });
    }

    /** Il primo abbonamento annuale a pagamento: è quello a cui si applicano i codici. */
    public function yearly(?int $planId = null): ?SubscriptionPlan
    {
        $plans = SubscriptionPlan::active()->where('price_yearly', '>', 0)->get();

        return $plans->firstWhere('id', $planId) ?? $plans->first();
    }

    /** Applica un codice sconto. Se non resta nulla da pagare, l'abbonamento è attivo subito. */
    public function applyCode(User $user, SubscriptionDiscountCode $code, ?int $planId = null): ?MemberSubscription
    {
        if (! $plan = $this->yearly($planId ?? $user->pendingSubscription()?->plan_id)) {
            return null;
        }

        $subscription = $this->save($user, $plan, 'yearly', $code);
        if ((float) $subscription->amount_due > 0) {
            return $subscription;
        }

        $subscription->update([
            'status' => SubscriptionStatus::Active,
            'payment_method' => PaymentMethod::Free,
            'starts_at' => now(),
            'ends_at' => self::endFor($subscription),
            'approved_at' => now(),
        ]);
        Activity::tellAdmins(new ActivityNotification('subscription_free', ['member' => $user->name, 'code' => $code->code], url('/admin/member-subscriptions'), null, '🎟️'));

        return $subscription;
    }

    /** Il membro dice di aver pagato: tocca a un admin verificare. */
    public function declarePayment(User $user, SubscriptionPlan $plan, string $billing, PaymentMethod $method, ?string $reference): MemberSubscription
    {
        // Lo sconto già applicato resta, anche se nel frattempo il mese è finito
        $code = $billing === 'yearly' ? $user->pendingSubscription()?->discountCode : null;
        $subscription = $this->save($user, $plan, $billing, $code, [
            'payment_method' => $method, 'payment_reference' => $reference, 'requested_at' => now(),
        ]);

        Activity::tellAdmins(new ActivityNotification('subscription_new', [
            'member' => $user->name,
            'plan' => $plan->name . ', ' . DiscountCodes::money((float) $subscription->amount_due),
        ], url('/admin/member-subscriptions'), null, '💳'));

        return $subscription;
    }

    /** Scadenza proposta quando un abbonamento parte oggi. */
    public static function endFor(MemberSubscription $subscription): ?Carbon
    {
        return match ($subscription->billing) {
            'yearly' => now()->addYear(),
            'monthly' => now()->addMonth(),
            default => null,
        };
    }

    /** Abbonamento partito: chi stava aspettando compare in K-Members e nei K-Meet. */
    public function started(MemberSubscription $subscription): void
    {
        $user = $subscription->user;
        if (! $user || ! self::date(self::SINCE) || $this->isEarlier($user) || ! $user->hasVerifiedEmail()) {
            return;
        }

        $user->memberProfile()->where('is_active', false)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', MemberProfileStatus::Suspended->value))
            ->update(['is_active' => true, 'is_visible_in_directory' => true, 'status' => MemberProfileStatus::Active]);
    }

    private function save(User $user, SubscriptionPlan $plan, string $billing, ?SubscriptionDiscountCode $code, array $extra = []): MemberSubscription
    {
        $price = $plan->priceFor($billing);
        $subscription = $user->pendingSubscription() ?? new MemberSubscription([
            'user_id' => $user->id, 'status' => SubscriptionStatus::Pending, 'requested_at' => now(),
        ]);
        $subscription->fill([
            'plan_id' => $plan->id,
            'billing' => $billing,
            'list_price' => $price,
            'discount_percent' => $code?->percent,
            'amount_due' => $code ? DiscountCodes::discounted($price, $code->percent) : $price,
            'discount_code_id' => $code?->id,
        ] + $extra)->save();

        return $subscription->setRelation('user', $user);
    }

    private static function date(string $key): ?Carbon
    {
        $value = SiteSetting::getCached($key);

        return filled($value) ? rescue(fn () => Carbon::parse($value), null, false) : null;
    }
}

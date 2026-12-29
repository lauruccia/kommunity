<?php

namespace App\Support;

use App\Models\MemberSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Features;
use WeakMap;

/**
 * Cosa può fare un membro con il suo abbonamento (Admin › Piani abbonamento).
 *
 * Il piano salva solo le funzioni SPENTE: vuoto = tutto incluso, e una funzione nuova nasce accesa.
 * Gli indirizzi qui sotto valgono per tutto: blocco delle pagine (middleware "activated"),
 * voci di menu, pulsanti e "La tua prossima mossa".
 * Admin e leader di Pianeta non hanno limiti, chi non ha un abbonamento attivo nemmeno.
 */
class PlanAbilities
{
    /** funzione => indirizzi, più l'eventuale feature flag che la accende per tutto il sito */
    public const ALL = [
        'directory'   => ['paths' => ['directory']],
        'one_to_one'  => ['paths' => ['one-to-one']],
        'kmatch'      => ['paths' => ['k-meet', 'regala-un-incontro'], 'feature' => 'ai_matching'],
        'events'      => ['paths' => ['events']],
        'messages'    => ['paths' => ['conversations']],
        'planet_chat' => ['paths' => ['pianeta/chat', 'pianeta/*/chat']],
        'referrals'   => ['paths' => ['referenze']],
        'board'       => ['paths' => ['bacheca'], 'feature' => 'opportunity_board'],
        'contacts'    => ['paths' => ['contatti'], 'feature' => 'my_contacts'],
        'qr_card'     => ['paths' => ['il-mio-qr'], 'feature' => 'qr_business_card'],
    ];

    private static ?WeakMap $blocked = null;

    /** @return array<string,string> tutte le funzioni, con il nome da mostrare */
    public static function labels(): array
    {
        return collect(self::ALL)->map(fn ($a, string $key) => __('subscription.ability_' . $key))->all();
    }

    /** @return array<int,string> le funzioni che il piano non include */
    public static function blockedIn(?SubscriptionPlan $plan): array
    {
        return array_values(array_intersect(array_keys(self::ALL), (array) $plan?->blocked_abilities));
    }

    /** @return array<int,string> caratteristiche del piano: funzioni incluse e accese sul sito, poi quelle scritte a mano */
    public static function featuresOf(SubscriptionPlan $plan): array
    {
        $included = collect(self::labels())->except(self::blockedIn($plan))
            ->filter(fn ($label, string $key) => ! isset(self::ALL[$key]['feature']) || Features::isOn(self::ALL[$key]['feature']));

        return $included->values()->merge(collect($plan->features)->map(fn ($f) => trim((string) ($f['item'] ?? $f))))
            ->filter()->unique(fn (string $text) => mb_strtolower($text))->values()->all();
    }

    /** @return array<int,string> le funzioni che questa persona non può usare */
    public static function blocked(?User $user): array
    {
        if (! $user) {
            return [];
        }
        self::$blocked ??= new WeakMap();

        return self::$blocked[$user] ??= self::resolve($user);
    }

    public static function can(?User $user, string $ability): bool
    {
        return ! in_array($ability, self::blocked($user), true);
    }

    /** Funzione spenta a cui porta l'indirizzo (relativo o completo), null se è libero. */
    public static function blockedByPath(?User $user, string $url): ?string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        foreach (self::blocked($user) as $ability) {
            foreach (self::ALL[$ability]['paths'] as $pattern) {
                if (\Illuminate\Support\Str::is([$pattern, $pattern . '/*'], $path)) {
                    return $ability;
                }
            }
        }

        return null;
    }

    /** Il flag del sito è negato a questa persona dal suo piano? */
    public static function blocksFeature(?User $user, string $flag): bool
    {
        $ability = array_search($flag, array_map(fn (array $a) => $a['feature'] ?? null, self::ALL), true);

        return $ability !== false && ! self::can($user, $ability);
    }

    /** @return array<int,int> chi non può usare la funzione (per i comandi pianificati) */
    public static function blockedUserIds(string $ability): array
    {
        $plans = SubscriptionPlan::query()->get()->filter(fn (SubscriptionPlan $plan) => in_array($ability, self::blockedIn($plan), true));

        return $plans->isEmpty() ? [] : User::query()
            ->whereIn('id', MemberSubscription::query()->whereIn('plan_id', $plans->pluck('id'))->select('user_id'))
            ->get()->reject(fn (User $user) => self::can($user, $ability))->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** CSS che nasconde, in ogni pagina, link e moduli verso le funzioni non incluse. */
    public static function css(?User $user): string
    {
        $selectors = [];
        foreach (self::blocked($user) as $ability) {
            $selectors[] = '[data-ability="' . $ability . '"]';
            foreach (self::ALL[$ability]['paths'] as $path) {
                foreach (['a' => 'href', 'form' => 'action'] as $tag => $attribute) {
                    if (str_contains($path, '*')) {
                        [$start, $end] = explode('*', $path);
                        $selectors[] = sprintf('%s[%s^="%s"][%2$s*="%s"]', $tag, $attribute, url($start) . '/', $end);
                        continue;
                    }
                    $url = url($path);
                    $selectors[] = sprintf('%s[%s="%s"]', $tag, $attribute, $url);
                    foreach (['/', '?', '#'] as $next) {
                        $selectors[] = sprintf('%s[%s^="%s"]', $tag, $attribute, $url . $next);
                    }
                }
            }
        }

        return $selectors === [] ? '' : implode(',', $selectors) . '{display:none!important}';
    }

    private static function resolve(User $user): array
    {
        $subscription = $user->activeSubscription();
        $blocked = $subscription?->isAccessible() ? self::blockedIn($subscription->plan) : [];

        return $blocked === [] || PlanetLeaders::isAdmin($user) || PlanetLeaders::chapterIds($user) !== [] ? [] : $blocked;
    }
}

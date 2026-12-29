<?php

namespace App\Support;

use App\Models\SiteSetting;

class MemberNavigation
{
    public const SETTING_KEY = 'member_navigation_visible_items';

    /**
     * @return array<string, array{label: string, route: string, active: string, requires_subscription_plans?: bool}>
     */
    public static function items(): array
    {
        return [
            'dashboard' => [
                'label' => 'nav.dashboard',
                'route' => 'dashboard',
                'active' => 'dashboard',
            ],
            'directory' => [
                'label' => 'nav.directory',
                'route' => 'directory.index',
                'active' => 'directory.*',
            ],
            'one_to_one' => [
                'label' => 'nav.one_to_one',
                'route' => 'one-to-ones.index',
                'active' => 'one-to-ones.*',
            ],
            'kmatch' => [
                'label' => 'nav.kmatch',
                'route' => 'kmatch.index',
                'active' => 'kmatch.*',
                'requires_feature' => 'ai_matching',
            ],
            'events' => [
                'label' => 'nav.events',
                'route' => 'events.index',
                'active' => 'events.*',
            ],
            // 'forum' => [
            //     'label' => 'nav.forum',
            //     'route' => 'forum.index',
            //     'active' => 'forum.*',
            // ],
            'messages' => [
                'label' => 'nav.messages',
                'route' => 'conversations.index',
                'active' => 'conversations.*',
            ],
            'planet_chat' => [
                'label' => 'nav.planet_chat',
                'route' => 'planet.chat.redirect',
                'active' => 'planet.chat.*',
            ],
            'board' => [
                'label' => 'nav.board',
                'route' => 'board.index',
                'active' => 'board.*',
                'requires_feature' => 'opportunity_board',
            ],
            'qr_card' => [
                'label' => 'nav.qr_card',
                'route' => 'qrcard.show',
                'active' => 'qrcard.*',
                'requires_feature' => 'qr_business_card',
            ],
            'contacts' => [
                'label' => 'nav.contacts',
                'route' => 'contacts.index',
                'active' => 'contacts.*',
                'requires_feature' => 'my_contacts',
            ],
            'planet_admin' => [
                'label' => 'nav.planet_admin',
                'route' => 'planet-admin.index',
                'active' => 'planet-admin.*',
            ],
            'discount_codes' => [
                'label' => 'nav.discount_codes',
                'route' => 'discount-codes.index',
                'active' => 'discount-codes.*',
            ],
            'leader_stats' => [
                'label' => 'nav.leader_stats',
                'route' => 'leader-stats.index',
                'active' => 'leader-stats.*',
                'requires_feature' => 'leader_stats',
                'requires_leader' => true,
            ],
            'referrals' => [
                'label' => 'nav.referrals',
                'route' => 'referrals.index',
                'active' => 'referrals.*',
            ],
            'faq' => [
                'label' => 'nav.faq',
                'route' => 'faq',
                'active' => 'faq',
            ],
            'subscription' => [
                'label' => 'nav.subscription',
                'route' => 'subscriptions.index',
                'active' => 'subscriptions.*',
                'requires_subscription_plans' => true,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::items())
            ->mapWithKeys(fn (array $item, string $key): array => [$key => __($item['label'])])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function enabledKeys(): array
    {
        $default = array_keys(self::items());
        $stored = SiteSetting::getCached(self::SETTING_KEY);

        if ($stored === null || $stored === '') {
            return $default;
        }

        $decoded = json_decode($stored, true);

        if (! is_array($decoded)) {
            return $default;
        }

        return array_values(array_intersect($default, $decoded));
    }

    /**
     * @return array<string, array{label: string, route: string, active: string, requires_subscription_plans?: bool}>
     */
    public static function visibleItems(bool $hasActiveSubscriptionPlans = true): array
    {
        // Account da attivare: le altre sezioni riporterebbero comunque all'abbonamento
        $activation = app(\App\Services\Activation::class);
        if ($activation->needed(auth()->user())) {
            return array_intersect_key(self::items(), array_flip(['subscription', 'faq']));
        }

        // Chi ha un abbonamento attivo lo trova nel menu anche se il suo piano non è più in vendita
        $hasActiveSubscriptionPlans = $hasActiveSubscriptionPlans || (auth()->user()?->hasActiveSubscription() ?? false);

        $enabledKeys = self::enabledKeys();

        $items = collect(self::items())
            ->only($enabledKeys)
            // Chi era iscritto prima dell'obbligo vede il suo abbonamento finché è attivo; dopo non gli si chiede nulla
            ->except($activation->isEarlier(auth()->user()) && ! auth()->user()->hasActiveSubscription() ? ['subscription'] : [])
            ->reject(fn (array $item): bool => ($item['requires_subscription_plans'] ?? false) && ! $hasActiveSubscriptionPlans)
            ->reject(fn (array $item): bool => isset($item['requires_feature']) && ! \App\Services\Features::enabled($item['requires_feature']))
            ->all();

        // K-Meet: voce nuova, compare quando la funzione è accesa anche se
        // l'elenco delle voci visibili era stato salvato prima che esistesse.
        if (! array_key_exists('kmatch', $items) && \App\Services\Features::enabled('ai_matching')) {
            $items = array_slice($items, 0, 3, true) + ['kmatch' => self::items()['kmatch']] + array_slice($items, 3, null, true);
        }

        // Voci nuove legate a un feature flag (bacheca, QR, statistiche leader): compaiono
        // quando la funzione è accesa, anche se l'elenco salvato in Impostazioni sito è precedente.
        foreach (['board', 'qr_card', 'contacts', 'leader_stats'] as $key) {
            $item = self::items()[$key];
            if (! array_key_exists($key, $items) && \App\Services\Features::enabled($item['requires_feature'])) {
                $items[$key] = $item;
            }
        }

        // Statistiche: solo per chi guida un Pianeta (o admin)
        if (array_key_exists('leader_stats', $items)) {
            $user = auth()->user();
            $isLeader = $user && (\App\Support\PlanetLeaders::isAdmin($user) || ! empty(\App\Support\PlanetLeaders::chapterIds($user)));
            if (! $isLeader) {
                unset($items['leader_stats']);
            }
        }

        // Gestione Pianeta: per chi ha almeno un permesso in un Pianeta, sempre visibile
        unset($items['planet_admin']);
        $user = auth()->user();
        if ($user && \App\Support\PlanetAccess::chapterIds($user) !== []) {
            $items['planet_admin'] = self::items()['planet_admin'];
        }

        // Codici sconto: sempre a portata di mano di chi li può dare
        unset($items['discount_codes']);
        if ($user && \App\Support\PlanetAccess::chapterIds($user, \App\Support\PlanetAccess::DISCOUNTS) !== []) {
            $items['discount_codes'] = self::items()['discount_codes'];
        }

        // Funzioni non incluse nell'abbonamento: stesse chiavi del menu
        $items = array_diff_key($items, array_flip(PlanAbilities::blocked($user)));

        if (! array_key_exists('faq', $items)) {
            $items['faq'] = self::items()['faq'];
        }

        return $items;
    }
}

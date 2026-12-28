<?php

namespace App\Providers;

use App\Models\AvailabilitySlot;
use App\Models\Conversation;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use App\Observers\UserObserver;
use App\Policies\AvailabilitySlotPolicy;
use App\Policies\ConversationPolicy;
use App\Policies\OneToOnePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Event;
use Illuminate\Notifications\Events\NotificationSending;
use App\Notifications\Listeners\BlockOptedOutEmails;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        User::observe(UserObserver::class);
        \App\Models\Event::observe(\App\Observers\EventObserver::class);
        foreach ([\App\Models\Referral::class, \App\Models\ProfileVideoAccessRequest::class, \App\Models\MemberSubscription::class,
            \App\Models\ForumCategoryProposal::class, \App\Models\ProfileSuggestion::class] as $model) {
            $model::observe(\App\Observers\OutcomeObserver::class);
        }

        // ── Policy registrations ─────────────────────────────────────────────
        // Registrazione esplicita: su hosting condiviso la cache delle classi
        // può impedire l'auto-discovery delle policy Laravel.
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(OneToOneRequest::class, OneToOnePolicy::class);
        Gate::policy(AvailabilitySlot::class, AvailabilitySlotPolicy::class);

        // ── Limite invii candidature (rotta pubblica /candidatura) ───────────
        // Per IP: max 3 invii ogni 10 minuti e 10 al giorno.
        RateLimiter::for('membership-apply', function (Request $request) {
            return [
                Limit::perMinutes(10, 3)->by('apply-10m|' . $request->ip()),
                Limit::perDay(10)->by('apply-day|' . $request->ip()),
            ];
        });

        // ── Channel custom Web Push ──────────────────────────────────────────
        // Le Notification possono usare 'web_push' nell'array via().
        $this->app->make(ChannelManager::class)->extend('web_push', function ($app) {
            return $app->make(WebPushChannel::class);
        });

        // ── Canale mail con link "Gestisci le email" / disiscrizione ─────────
        $this->app->make(ChannelManager::class)->extend('mail', function ($app) {
            return $app->make(\App\Notifications\Channels\KommunityMailChannel::class);
        });

        // ── Preferenze email: blocca le email delle categorie disattivate ────
        Event::listen(NotificationSending::class, BlockOptedOutEmails::class);
    }
}

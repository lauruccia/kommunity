<?php

namespace App\Observers;

use App\Enums\ReferralStatus;
use App\Enums\SubscriptionStatus;
use App\Models\ForumCategoryProposal;
use App\Models\MemberSubscription;
use App\Models\ProfileSuggestion;
use App\Models\ProfileVideoAccessRequest;
use App\Models\Referral;
use App\Notifications\ActivityNotification;
use App\Services\Activity;
use Illuminate\Database\Eloquent\Model;

/**
 * Quando una richiesta riceve risposta, chi l'ha fatta lo viene a sapere: vale sia dal sito sia da /admin.
 * Le conferme (referenza confermata, abbonamento approvato) hanno già il loro avviso.
 */
class OutcomeObserver
{
    public function updated(Model $model): void
    {
        if (! $model->wasChanged('status')) {
            return;
        }

        match (true) {
            $model instanceof Referral => $this->referral($model),
            $model instanceof ProfileVideoAccessRequest => $this->video($model),
            $model instanceof MemberSubscription => $this->subscription($model),
            $model instanceof ForumCategoryProposal => $this->answered($model, 'category', $model->name, route('forum.index'), 'messages'),
            $model instanceof ProfileSuggestion => $this->answered($model, 'suggestion', $model->value, route('profile.edit')),
            default => null,
        };
    }

    private function referral(Referral $r): void
    {
        $key = match (true) {
            $r->status === ReferralStatus::InProgress && $r->getOriginal('status') === ReferralStatus::Sent => 'referral_taken',
            $r->status === ReferralStatus::Cancelled => 'referral_cancelled',
            $r->status === ReferralStatus::Rejected => 'referral_rejected',
            default => null,
        };
        if (! $key) {
            return;
        }

        $params = ['client' => $r->client?->name ?? $r->title, 'pro' => $r->recipient?->name ?? '—'];
        $people = ['inviate' => $r->sender] + ($key === 'referral_taken' ? [] : ['ricevute' => $r->recipient]);
        foreach ($people as $tab => $person) {
            if ($person && $person->id !== auth()->id()) {
                Activity::tell($person, new ActivityNotification($key, $params, route('referrals.index', ['tab' => $tab]), 'referrals', '🔗'));
            }
        }
    }

    private function video(ProfileVideoAccessRequest $request): void
    {
        if (! in_array($request->status, ['accepted', 'declined'], true)) {
            return;
        }
        $slug = $request->recipient?->memberOnepage?->slug;
        Activity::tell($request->requester, new ActivityNotification(
            'video_' . $request->status,
            ['name' => $request->recipient?->name ?? '—'],
            $slug ? route('members.show', $slug) : route('directory.index'),
            'one_to_one',
            '▶️',
        ));
    }

    private function subscription(MemberSubscription $subscription): void
    {
        $key = match ($subscription->status) {
            SubscriptionStatus::Rejected => 'subscription_rejected',
            SubscriptionStatus::Trial => 'subscription_trial',
            default => null,
        };
        if ($key) {
            Activity::tell($subscription->user, new ActivityNotification($key, [
                'plan' => $subscription->plan?->name ?? 'Kommunity',
                'date' => $subscription->trial_ends_at?->format('d/m/Y') ?? '—',
            ], route('subscriptions.index'), null, '💳'));
        }
    }

    private function answered(Model $model, string $what, string $name, string $url, ?string $category = null): void
    {
        if (in_array($model->status, ['approved', 'rejected'], true)) {
            Activity::tell($model->user, new ActivityNotification("{$what}_{$model->status}", ['name' => $name], $url, $category, '💡'));
        }
    }
}

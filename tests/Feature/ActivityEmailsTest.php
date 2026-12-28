<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\ReferralStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Chapter;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\FeatureFlag;
use App\Models\ForumCategory;
use App\Models\ForumCategoryProposal;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\MemberSubscription;
use App\Models\OneToOneCommitment;
use App\Models\OpportunityPost;
use App\Models\PlanetChatMessage;
use App\Models\ProfileSuggestion;
use App\Models\ProfileVideoAccessRequest;
use App\Models\Referral;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\DailyActivityNotification;
use App\Notifications\EventAcquaintanceNotification;
use App\Notifications\EventCancelledNotification;
use App\Notifications\EventGuestNotification;
use App\Notifications\ForumReplyNotification;
use App\Notifications\OneToOneCommitmentNotification;
use App\Notifications\ReferralConfirmedNotification;
use App\Notifications\ReferralValueDeclaredNotification;
use App\Services\EmailPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Ogni attività avvisa per email chi è coinvolto; quelle di gruppo finiscono nel riepilogo del giorno. */
class ActivityEmailsTest extends TestCase
{
    use RefreshDatabase;

    private Chapter $planet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->planet = Chapter::query()->create(['name' => 'Milano', 'slug' => 'milano', 'is_active' => true]);
    }

    private function flag(string $key, bool $on = true): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => $on]);
        Cache::flush();
    }

    private function member(string $name, ?Chapter $planet = null): User
    {
        $planet ??= $this->planet;
        $user = User::factory()->create(['name' => $name, 'last_seen_at' => now()->subWeek()]);
        $user->memberProfile->forceFill(['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => MemberProfileStatus::Active, 'active_chapter_id' => $planet->id])->saveQuietly();
        DB::table('chapter_members')->insert(['chapter_id' => $planet->id, 'user_id' => $user->id, 'status' => 'active',
            'joined_at' => now()->subMonth(), 'created_at' => now()->subMonth(), 'updated_at' => now()]);

        return $user->fresh();
    }

    private function admin(): User
    {
        $admin = $this->member('Ada Admin');
        $admin->assignRole(Role::findOrCreate('super-admin'));

        return $admin;
    }

    private function event(array $data = []): Event
    {
        return Event::query()->create($data + ['title' => 'Aperitivo', 'slug' => 'aperitivo-' . Str::random(6), 'type' => 'online',
            'organizer_id' => User::factory()->create()->id, 'starts_at' => now()->addDays(5), 'location' => 'Sala A',
            'status' => 'published', 'is_published' => true, 'audience_type' => 'all'])->fresh();
    }

    private function assertTold(User $user, string $key, int $times = 1): void
    {
        $sent = Notification::sent($user, ActivityNotification::class, fn ($n, $channels) => $n->key === $key && in_array('mail', $channels, true));
        $this->assertCount($times, $sent, $key);
        // L'email si compone davvero, senza testi mancanti
        foreach ($sent as $n) {
            $html = (string) $n->toMail($user)->render();
            $this->assertStringNotContainsString('activity.', $html . $n->toMail($user)->subject);
            $this->assertDoesNotMatchRegularExpression('/(^|\s):[a-z]+/', $n->toMail($user)->subject . ' ' . implode(' ', $n->toMail($user)->introLines));
        }
    }

    public function test_referral_steps_reach_the_people_involved_by_email(): void
    {
        [$sender, $pro, $client] = [$this->member('Sara'), $this->member('Paolo'), $this->member('Carla')];
        $new = fn () => Referral::query()->create(['sender_id' => $sender->id, 'recipient_id' => $pro->id, 'client_user_id' => $client->id,
            'title' => 'x', 'description' => 'y', 'priority' => '3', 'status' => ReferralStatus::Sent])->fresh();
        $r = $new();

        $this->actingAs($pro)->patch(route('referrals.acknowledge', $r))->assertRedirect();
        $this->assertTold($sender, 'referral_taken');
        $this->actingAs($pro)->patch(route('referrals.declare', $r))->assertRedirect();
        $this->actingAs($client)->patch(route('referrals.client-confirm', $r))->assertRedirect();
        $mail = fn ($n, $channels) => in_array('mail', $channels, true);
        Notification::assertSentTo($client, ReferralValueDeclaredNotification::class, $mail);
        Notification::assertSentTo($sender, ReferralValueDeclaredNotification::class, $mail);
        Notification::assertSentTo($sender, ReferralConfirmedNotification::class, $mail);

        auth()->login($pro);
        $new()->update(['status' => ReferralStatus::Cancelled]);
        $this->assertTold($sender, 'referral_cancelled');
        $this->assertTold($pro, 'referral_cancelled', 0);

        auth()->login($this->admin());
        $new()->update(['status' => ReferralStatus::Rejected]);
        $this->assertTold($sender, 'referral_rejected');
        $this->assertTold($pro, 'referral_rejected');
    }

    public function test_event_sign_up_changes_and_cancellation(): void
    {
        $this->flag('event_guests');
        $me = $this->member('Mario');
        $event = $this->event(['guests_open' => true]);
        $guest = EventGuest::query()->create(['event_id' => $event->id, 'name' => 'Gino Ospite', 'email' => 'gino@example.test',
            'profession' => 'Grafico', 'locale' => 'it', 'token' => Str::random(32), 'reminder_sent_at' => now()]);

        $this->actingAs($me)->post(route('events.register', $event), ['status' => 'attending'])->assertRedirect();
        $this->actingAs($me)->post(route('events.register', $event), ['status' => 'attending'])->assertRedirect();
        $this->assertTold($me, 'event_registered');
        $no = $this->member('Nina');
        $this->actingAs($no)->post(route('events.register', $event), ['status' => 'not_interested'])->assertRedirect();

        $event->registrations()->update(['reminder_sent_at' => now()]);
        auth()->login($this->admin());
        $event->update(['title' => 'Aperitivo di Natale']);
        $this->assertTold($me, 'event_changed', 0);
        $event->update(['starts_at' => now()->addDays(8)]);
        $this->assertTold($me, 'event_changed');
        $this->assertTold($no, 'event_changed', 0);
        $this->assertNull($event->registrations()->where('user_id', $me->id)->value('reminder_sent_at'));
        $this->assertNull($guest->fresh()->reminder_sent_at);
        Notification::assertSentOnDemand(EventGuestNotification::class, fn ($n) => $n->kind === 'changed'
            && str_contains((string) $n->toMail(new \stdClass)->render(), 'Sala A'));

        $event->update(['status' => 'cancelled']);
        $event->update(['location' => 'Altrove']);
        Notification::assertSentToTimes($me, EventCancelledNotification::class, 1);
        $this->assertTold($me, 'event_changed');
        Notification::assertNotSentTo($no, EventCancelledNotification::class);
    }

    public function test_past_events_and_drafts_tell_nobody(): void
    {
        $me = $this->member('Mario');
        foreach ([['starts_at' => now()->subDay()], ['is_published' => false, 'status' => 'draft']] as $data) {
            $event = $this->event($data);
            $event->attendees()->attach($me->id, ['status' => 'attending', 'registered_at' => now()]);
            $event->update(['location' => 'Sala B']);
        }
        Notification::assertNothingSentTo($me);
    }

    public function test_video_answer_forum_category_suggestion_and_subscription(): void
    {
        [$me, $other, $admin] = [$this->member('Mario'), $this->member('Olga'), $this->admin()];
        foreach (['accepted', 'declined'] as $answer) {
            $video = ProfileVideoAccessRequest::query()->updateOrCreate(['requester_id' => $me->id, 'recipient_id' => $other->id], ['status' => 'pending', 'requested_at' => now()]);
            $this->actingAs($other)->patch(route('profile-video-access.respond', $video), ['status' => $answer])->assertRedirect();
            $this->assertTold($me, 'video_' . $answer);
        }

        $this->actingAs($me)->post(route('forum.category-proposals.store'), ['name' => 'Fiere'])->assertRedirect();
        $this->assertTold($admin, 'category_new');
        ForumCategoryProposal::query()->first()->update(['status' => 'approved']);
        $this->assertTold($me, 'category_approved');

        $this->actingAs($me)->post(route('profile.suggestions.store'), ['type' => 'profession', 'value' => 'Liutaio'])->assertRedirect();
        $this->assertTold($admin, 'suggestion_new');
        ProfileSuggestion::query()->first()->update(['status' => 'rejected', 'admin_notes' => 'nota interna']);
        $this->assertTold($me, 'suggestion_rejected');

        $plan = SubscriptionPlan::query()->create(['name' => 'Oro', 'slug' => 'oro', 'type' => 'directory', 'price' => 10, 'is_active' => true]);
        $this->actingAs($me)->post(route('subscriptions.request'), ['plan_id' => $plan->id, 'payment_method' => 'bank_transfer'])->assertSessionHasNoErrors();
        $this->assertTold($admin, 'subscription_new');
        MemberSubscription::query()->first()->update(['status' => SubscriptionStatus::Rejected]);
        $this->assertTold($me, 'subscription_rejected');
    }

    public function test_forum_reply_reaches_everyone_who_took_part_without_flooding(): void
    {
        [$author, $anna, $bruno] = [$this->member('Aldo'), $this->member('Anna'), $this->member('Bruno')];
        $cat = ForumCategory::query()->create(['name' => 'G', 'slug' => 'g', 'is_active' => true]);
        $thread = ForumThread::query()->create(['forum_category_id' => $cat->id, 'user_id' => $author->id, 'chapter_id' => $this->planet->id, 'title' => 'Fiera', 'slug' => 'fiera']);
        ForumPost::query()->create(['forum_thread_id' => $thread->id, 'user_id' => $anna->id, 'content' => 'Io ci vado']);

        foreach ([1, 2] as $i) {
            $this->actingAs($bruno)->post(route('forum.reply', $thread), ['content' => "Anche io $i"])->assertRedirect();
        }
        $mails = fn (User $u) => Notification::sent($u, ForumReplyNotification::class, fn ($n, $ch) => in_array('mail', $ch, true))->count();
        $this->assertSame(2, $mails($author));
        $this->assertSame(1, $mails($anna));
        Notification::assertSentToTimes($anna, ForumReplyNotification::class, 2);
        Notification::assertNothingSentTo($bruno);
        $n = Notification::sent($anna, ForumReplyNotification::class)->first();
        $this->assertStringContainsString('a cui hai partecipato', implode(' ', $n->toMail($anna)->introLines));
    }

    public function test_first_steps_and_event_acquaintances_have_an_email(): void
    {
        [$a, $b] = [$this->member('Anna'), $this->member('Bruno')];
        $step = new OneToOneCommitment(['author_id' => $a->id, 'recipient_id' => $b->id, 'one_to_one_request_id' => 1, 'text' => 'Ti presento Marco', 'due_on' => now()->addWeek()]);
        foreach (['it', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach ([OneToOneCommitmentNotification::CREATED => $b, OneToOneCommitmentNotification::KEPT => $a] as $stage => $user) {
                $n = new OneToOneCommitmentNotification($step, $stage);
                $this->assertContains('mail', $n->via($user));
                $this->assertStringNotContainsString('oto.step', $n->toMail($user)->subject . $n->toMail($user)->render());
            }
        }
        $n = new EventAcquaintanceNotification($this->event(), $b);
        $this->assertContains('mail', $n->via($a));
        $this->assertStringContainsString('Aperitivo', (string) $n->toMail($a)->render());
        $this->assertNotContains('mail', (new EventAcquaintanceNotification($this->event(), $b, false))->via($a));
    }

    public function test_daily_summary_groups_what_was_not_seen_and_is_sent_once(): void
    {
        $this->flag('daily_digest');
        $this->flag('opportunity_board');
        [$me, $marco] = [$this->member('Mario'), $this->member('Marco')];
        $elsewhere = $this->member('Elsa', Chapter::query()->create(['name' => 'Roma', 'slug' => 'roma', 'is_active' => true]));
        $cat = ForumCategory::query()->create(['name' => 'G', 'slug' => 'g', 'is_active' => true]);
        PlanetChatMessage::query()->create(['chapter_id' => $this->planet->id, 'user_id' => $marco->id, 'body' => 'Buongiorno']);
        PlanetChatMessage::query()->create(['chapter_id' => $this->planet->id, 'user_id' => $marco->id, 'body' => 'Ci siete?']);
        ForumThread::query()->create(['forum_category_id' => $cat->id, 'user_id' => $marco->id, 'chapter_id' => $this->planet->id, 'title' => 'Fiera [clic](https://male.test)', 'slug' => 'f']);
        OpportunityPost::query()->create(['chapter_id' => $this->planet->id, 'user_id' => $marco->id, 'type' => 'seek', 'title' => 'Cerco idraulico', 'body' => 'Per un bagno', 'expires_at' => now()->addWeek()]);
        $mine = $this->event(['title' => 'La mia cena', 'organizer_id' => $me->id]);
        $mine->attendees()->attach($marco->id, ['status' => 'attending', 'registered_at' => now()]);
        $this->travel(1)->minutes();

        $this->artisan('kommunity:daily-activity')->assertSuccessful();
        $this->artisan('kommunity:daily-activity')->assertSuccessful();
        Notification::assertSentToTimes($me, DailyActivityNotification::class, 1);
        $n = Notification::sent($me, DailyActivityNotification::class)->first();
        $this->assertSame('daily', EmailPreferences::categoryFor($n));
        $html = (string) $n->toMail($me)->render();
        foreach (['2 nuovi messaggi, da Marco', 'Fiera clic', 'Cerco idraulico', 'Marco partecipa a La mia cena'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('href="https://male.test"', $html);
        // Marco: solo l'evento nuovo non c'è (partecipa già), il resto l'ha scritto lui
        Notification::assertNotSentTo($marco, DailyActivityNotification::class);
        // Un altro Pianeta: vede solo l'evento aperto a tutti
        $data = Notification::sent($elsewhere, DailyActivityNotification::class)->first()->data;
        $this->assertNull($data['chat']);
        $this->assertSame([], $data['threads']);
        $this->assertCount(1, $data['events']);
    }

    public function test_daily_summary_skips_who_already_looked_opted_out_or_when_off(): void
    {
        [$seen, $out, $writer] = [$this->member('Sara'), $this->member('Olga'), $this->member('Walter')];
        PlanetChatMessage::query()->create(['chapter_id' => $this->planet->id, 'user_id' => $writer->id, 'body' => 'Ciao']);
        $this->travel(1)->minutes();
        $seen->forceFill(['last_seen_at' => now()])->saveQuietly();
        EmailPreferences::update($out, ['daily' => false]);

        $this->flag('daily_digest', false);
        $this->artisan('kommunity:daily-activity')->assertSuccessful();
        $this->flag('daily_digest');
        $this->artisan('kommunity:daily-activity')->assertSuccessful();
        Notification::assertNothingSent();
        $this->actingAs($seen)->get(route('profile.notifications.edit'))->assertOk()->assertSee(__('email_prefs.cat_daily'));
    }

    public function test_texts_exist_in_both_languages(): void
    {
        foreach (['activity', 'digest', 'email_prefs', 'event_guests', 'oto'] as $file) {
            [$it, $en] = array_map(fn ($l) => array_keys(Arr::dot(require lang_path("$l/$file.php"))), ['it', 'en']);
            $this->assertEqualsCanonicalizing($it, $en, $file);
        }
    }

    /** Ogni avviso di attività ha l'email; chi non ce l'ha è elencato qui con il motivo. */
    public function test_every_notification_can_send_an_email(): void
    {
        $withoutMail = ['ReferralClientConfirmedNotification']; // solo per gli admin, non chiede nulla
        foreach (File::files(app_path('Notifications')) as $file) {
            $name = $file->getFilenameWithoutExtension();
            if (! str_ends_with($name, 'Notification') || in_array($name, [...$withoutMail, 'VerifyEmailNotification'], true)) {
                continue;
            }
            $this->assertMatchesRegularExpression("/\\['mail'/", $file->getContents(), $name);
        }
    }
}

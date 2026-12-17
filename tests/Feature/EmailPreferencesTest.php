<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\NewMessageNotification;
use App\Services\EmailPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailPreferencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_user_can_turn_off_a_category_from_the_page(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('profile.notifications.edit'))->assertOk()->assertSee('Notifiche e K-Match');

        $this->actingAs($user)->patch(route('profile.notifications.update'), [
            'email' => ['one_to_one' => '1', 'messages' => '0', 'referrals' => '1', 'events' => '1', 'matches' => '0'],
            'match_enabled' => '0', 'match_frequency' => 'monthly', 'match_scope' => 'region',
        ])->assertRedirect();

        $user->refresh();
        $this->assertFalse(EmailPreferences::allows($user, 'messages'));
        $this->assertTrue(EmailPreferences::allows($user, 'one_to_one'));
        $this->assertFalse($user->memberProfile->match_enabled);
        $this->assertSame('monthly', $user->memberProfile->match_frequency);
    }

    public function test_opted_out_mail_is_blocked_but_service_mail_is_not(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        EmailPreferences::update($user, ['messages' => false]);

        $blocked = new NotificationSending($user->fresh(), (new \ReflectionClass(NewMessageNotification::class))->newInstanceWithoutConstructor(), 'mail');
        $this->assertFalse(Event::until($blocked) !== false);

        $database = new NotificationSending($user->fresh(), (new \ReflectionClass(NewMessageNotification::class))->newInstanceWithoutConstructor(), 'database');
        $this->assertTrue(Event::until($database) !== false);
    }

    public function test_signed_unsubscribe_link_works_without_login(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $url = EmailPreferences::unsubscribeUrl($user, 'matches');

        $this->get($url)->assertOk()->assertSee('Disiscrizione');
        $this->assertTrue(EmailPreferences::allows($user->fresh(), 'matches'));

        $this->post($url)->assertOk();
        $this->assertFalse(EmailPreferences::allows($user->fresh(), 'matches'));

        // Link manomesso
        $this->get(URL::route('email.unsubscribe', ['user' => $user->id, 'category' => 'events']))->assertForbidden();
    }
}

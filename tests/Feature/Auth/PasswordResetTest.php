<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_password_messages_are_translated(): void
    {
        foreach (['it' => 'Non troviamo nessun account', 'en' => 'find an account'] as $locale => $text) {
            // Come in produzione: nessun ripiego su un'altra lingua.
            app('translator')->setFallback($locale);

            $this->withSession(['locale' => $locale])
                ->from('/forgot-password')
                ->followingRedirects()
                ->post('/forgot-password', ['email' => 'nessuno@example.com'])
                ->assertOk()
                ->assertSee($text)
                ->assertDontSee('passwords.user');

            foreach (['reset', 'sent', 'throttled', 'token', 'user'] as $key) {
                $this->assertFileExists(lang_path("{$locale}/passwords.php"));
                $this->assertArrayHasKey($key, require lang_path("{$locale}/passwords.php"));
            }
        }
    }
}

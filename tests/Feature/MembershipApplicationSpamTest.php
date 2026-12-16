<?php

namespace Tests\Feature;

use App\Models\MembershipApplication;
use App\Services\FormSpamGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MembershipApplicationSpamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
    }

    private function payload(array $overrides = [], int $openedSecondsAgo = 30): array
    {
        return array_merge([
            'name'           => 'Mario Rossi',
            'email'          => 'mario.rossi@example.com',
            'phone'          => '+39 333 1234567',
            'applicant_type' => 'privato',
            'profession'     => 'Commercialista',
            FormSpamGuard::HONEYPOT_FIELD  => '',
            FormSpamGuard::TIMESTAMP_FIELD => Crypt::encryptString((string) (time() - $openedSecondsAgo)),
        ], $overrides);
    }

    public function test_real_applicant_is_saved(): void
    {
        $this->post(route('membership.apply'), $this->payload())
            ->assertSessionHas('membership_applied')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('membership_applications', 1);
    }

    public function test_honeypot_fakes_success_without_saving(): void
    {
        $this->post(route('membership.apply'), $this->payload([FormSpamGuard::HONEYPOT_FIELD => 'http://spam.example']))
            ->assertSessionHas('membership_applied');

        $this->assertDatabaseCount('membership_applications', 0);
        Mail::assertNothingSent();
    }

    public function test_too_fast_submission_is_dropped(): void
    {
        $this->post(route('membership.apply'), $this->payload([], 1))
            ->assertSessionHas('membership_applied');

        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_missing_or_forged_timestamp_is_dropped(): void
    {
        $data = $this->payload();
        unset($data[FormSpamGuard::TIMESTAMP_FIELD]);
        $this->post(route('membership.apply'), $data);

        $this->post(route('membership.apply'), $this->payload([FormSpamGuard::TIMESTAMP_FIELD => '1700000000']));

        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_links_in_text_fields_are_rejected(): void
    {
        $this->post(route('membership.apply'), $this->payload(['profession' => 'Casino online https://slot.example']))
            ->assertSessionHasErrors('profession');

        $this->post(route('membership.apply'), $this->payload(['name' => 'Win BIG www.slot.example']))
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_accented_and_compound_names_are_accepted(): void
    {
        $this->post(route('membership.apply'), $this->payload(['name' => "Niccolò D'Angelo-Bianchi"]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('membership_applications', 1);
    }

    public function test_turnstile_failure_shows_error(): void
    {
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

        $this->post(route('membership.apply'), $this->payload(['cf-turnstile-response' => 'bad']))
            ->assertSessionHasErrors('captcha');

        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_turnstile_success_saves(): void
    {
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

        $this->post(route('membership.apply'), $this->payload(['cf-turnstile-response' => 'ok']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('membership_applications', 1);
    }

    public function test_rate_limit_blocks_fourth_submission_in_ten_minutes(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->post(route('membership.apply'), $this->payload(['email' => "user{$i}@example.com"]))
                ->assertRedirect();
        }

        $this->post(route('membership.apply'), $this->payload(['email' => 'user4@example.com']))
            ->assertStatus(429);
    }

    public function test_form_renders_spam_guard_fields(): void
    {
        $html = \Illuminate\Support\Facades\Blade::render('<x-spam-guard />');

        $this->assertStringContainsString('name="company_website"', $html);
        $this->assertStringContainsString('name="_form_ts"', $html);
        $this->assertStringNotContainsString('cf-turnstile', $html);
    }
}

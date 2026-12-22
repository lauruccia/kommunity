<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberOnepagePublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_onepage_is_public_without_navigation_for_guests(): void
    {
        $user = User::factory()->create([
            'name' => 'Test Membro',
        ]);

        $response = $this->get(route('members.show', $user->memberOnepage->slug));

        $response->assertOk();
        $response->assertSee('Test Membro');
        $response->assertDontSee('Dashboard');
        $response->assertDontSee('One-to-one');
        $response->assertDontSee('Messaggi');
    }

    public function test_member_onepage_shows_profile_texts_when_profile_is_newer(): void
    {
        $user = User::factory()->create([
            'name' => 'Test Membro',
        ]);

        $user->memberOnepage->forceFill([
            'intro_text' => 'Bio breve vecchia',
            'about_text' => 'Bio vecchia',
            'services_text' => 'Servizi vecchi',
            'updated_at' => now()->subHour(),
        ])->saveQuietly();

        $user->memberProfile->forceFill([
            'short_bio' => 'Bio breve admin',
            'bio' => 'Bio admin',
            'services' => 'Servizi admin',
            'updated_at' => now(),
        ])->saveQuietly();

        $response = $this->get(route('members.show', $user->memberOnepage->slug));

        $response->assertOk();
        $response->assertSee('Bio breve admin');
        $response->assertSee('Bio admin');
        $response->assertSee('Servizi admin');
        $response->assertDontSee('Bio breve vecchia');
        $response->assertDontSee('Bio vecchia');
        $response->assertDontSee('Servizi vecchi');
    }

    public function test_faq_requires_login(): void
    {
        $this->get(route('faq'))->assertRedirect(route('login'));
    }

    public function test_logged_in_user_can_open_faq(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('faq'))
            ->assertOk()
            ->assertSee('FAQ Kommunity');
    }

    public function test_secondary_button_is_readable_on_light_pages(): void
    {
        $css = file_get_contents(public_path('css/kommunity.css'));

        // Regola di base (pagine chiare): niente testo chiaro del tema scuro.
        preg_match_all('/^\.km-button-secondary \{([^}]*)\}/m', $css, $rules);

        $this->assertNotEmpty($rules[1]);
        $this->assertStringNotContainsString('--km-text)', implode('', $rules[1]));
        $this->assertStringContainsString('.km-bg-dark .km-button-secondary', $css);
        $this->assertStringContainsString('.km-events-shell .km-button-secondary', $css);
    }
}

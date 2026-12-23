<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Impersonificazione: entrare come un membro e tornare al proprio account admin. */
class ImpersonateTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('super-admin', 'web');
        Role::findOrCreate('leader-capitolo', 'web');

        $this->admin = User::factory()->create(['password' => Hash::make('password-admin')]);
        $this->admin->assignRole('super-admin');
    }

    public function test_admin_can_impersonate_and_go_back(): void
    {
        $member = User::factory()->create(['password' => Hash::make('password-membro')]);

        $this->actingAs($this->admin)->post('/admin/impersonate/'.$member->id)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);

        $this->post('/admin/impersonate/stop')
            ->assertRedirect('/admin/users')
            ->assertSessionMissing('impersonating_admin_id');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_exit_works_while_impersonating_an_unverified_member(): void
    {
        $member = User::factory()->unverified()->create();

        $this->actingAs($member)->withSession(['impersonating_admin_id' => $this->admin->id])
            ->post('/admin/impersonate/stop')->assertRedirect('/admin/users');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_admin_panel_stays_open_when_switching_between_the_two_accounts(): void
    {
        $leader = User::factory()->create(['password' => Hash::make('password-leader')]);
        $leader->assignRole('leader-capitolo');

        $this->actingAs($this->admin)->get('/admin')->assertOk();

        $this->post('/admin/impersonate/'.$leader->id);
        $this->get('/admin')->assertOk();
        $this->assertAuthenticatedAs($leader);

        $this->post('/admin/impersonate/stop');
        $this->get('/admin')->assertOk();
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_a_member_cannot_impersonate_nor_gain_admin_from_the_exit_address(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($member)->post('/admin/impersonate/'.$other->id)->assertForbidden();
        $this->post('/admin/impersonate/stop')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
    }

    public function test_banner_is_shown_in_both_languages(): void
    {
        $member = User::factory()->create(['name' => 'Linda Prova', 'locale' => 'it']);
        $session = ['impersonating_admin_id' => $this->admin->id];

        $this->actingAs($member)->withSession($session)->get(route('profile.edit'))
            ->assertOk()->assertSee('km-impersonate-bar')->assertSee('Stai navigando come')->assertSee('Linda Prova');
        $member->forceFill(['locale' => 'en'])->save();
        $this->withSession($session)->get(route('profile.edit'))
            ->assertOk()->assertSee('You are browsing as')->assertSee('Stop impersonating');
    }
}

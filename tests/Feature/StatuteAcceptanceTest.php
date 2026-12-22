<?php

namespace Tests\Feature;

use App\Filament\Resources\MembershipApplications\Pages\ListMembershipApplications;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Chapter;
use App\Models\MembershipApplication;
use App\Models\Page;
use App\Models\User;
use App\Services\FormSpamGuard;
use App\Services\Statute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StatuteAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
    }

    private function publish(string $content = '<p>Articolo 1</p>'): string
    {
        $page = Page::where('slug', Statute::PAGE_SLUG)->firstOrFail();
        $page->update(['content' => $content, 'is_published' => true]);

        return Statute::hash($page->fresh());
    }

    private function register(array $extra = [])
    {
        User::where('referral_code', 'invito')->exists() || User::factory()->create(['referral_code' => 'invito']);

        return $this->post('/register', $extra + [
            'name' => 'Nuovo Membro',
            'email' => 'nuovo@example.com',
            'phone' => '+39 333 7654321',
            'invited_by_name' => 'Mario Rossi',
            'referral_code' => 'invito',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
    }

    private function apply(array $extra = [])
    {
        return $this->post(route('membership.apply'), $extra + [
            'name' => 'Mario Rossi',
            'email' => 'mario.rossi@example.com',
            'phone' => '+39 333 1234567',
            'applicant_type' => 'privato',
            'profession' => 'Commercialista',
            FormSpamGuard::HONEYPOT_FIELD => '',
            FormSpamGuard::TIMESTAMP_FIELD => Crypt::encryptString((string) (time() - 30)),
        ]);
    }

    /** @return array<int, string> i tre ingressi pubblici */
    private function entryPages(): array
    {
        $owner = User::factory()->create(['name' => 'Anna Bianchi', 'referral_code' => 'anna']);
        $owner->memberOnepage()->updateOrCreate([], ['slug' => 'anna-bianchi', 'is_active' => true]);

        return ['/register?ref=anna', '/', '/card/anna-bianchi'];
    }

    public function test_nothing_changes_until_the_statute_is_published(): void
    {
        foreach ($this->entryPages() as $url) {
            $this->get($url)->assertOk()->assertDontSee(Statute::FIELD);
        }

        $this->apply()->assertSessionHasNoErrors();
        $this->register()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('membership_applications', 1);
        $this->assertNull(User::where('email', 'nuovo@example.com')->firstOrFail()->statute_accepted_at);
        $this->assertDatabaseCount('statute_versions', 0);
    }

    public function test_published_but_empty_statute_is_not_requested(): void
    {
        $this->publish('<p>&nbsp;</p><p><br></p>');

        $this->assertFalse(Statute::isActive());
        $this->register()->assertSessionHasNoErrors();
    }

    public function test_all_entry_pages_show_the_checkbox_and_link_when_published(): void
    {
        $hash = $this->publish();

        foreach ($this->entryPages() as $url) {
            $this->get($url)->assertOk()
                ->assertSee('name="' . Statute::FIELD . '"', false)
                ->assertSee($hash)
                ->assertSee(route('page.show', 'statuto'));
        }

        $this->get('/pagina/statuto')->assertOk()->assertSee('Articolo 1');
    }

    public function test_acceptance_is_required_and_recorded_on_registration(): void
    {
        $hash = $this->publish();

        $this->register()->assertSessionHasErrors(Statute::FIELD);
        $this->assertDatabaseMissing('users', ['email' => 'nuovo@example.com']);

        $this->register([Statute::FIELD => $hash])->assertSessionHasNoErrors();

        $user = User::where('email', 'nuovo@example.com')->firstOrFail();
        $this->assertNotNull($user->statute_accepted_at);
        $this->assertDatabaseHas('statute_versions', ['id' => $user->statute_version_id, 'hash' => $hash, 'content' => '<p>Articolo 1</p>']);
    }

    public function test_changed_statute_must_be_accepted_again(): void
    {
        $old = $this->publish();
        $new = $this->publish('<p>Articolo 1 modificato</p>');

        $this->apply([Statute::FIELD => $old])->assertSessionHasErrors([Statute::FIELD => __('statute.changed')]);
        $this->apply([Statute::FIELD => $new])->assertSessionHasNoErrors();
    }

    public function test_acceptance_moves_from_application_to_the_new_member(): void
    {
        $hash = $this->publish();
        $this->apply()->assertSessionHasErrors(Statute::FIELD);
        $this->apply([Statute::FIELD => $hash])->assertSessionHasNoErrors();

        $application = MembershipApplication::firstOrFail();
        $chapter = Chapter::create(['name' => 'Kosmos', 'slug' => 'kosmos-test', 'is_active' => true]);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super-admin'));
        $this->actingAs($admin);

        Livewire::test(ListMembershipApplications::class)
            ->assertTableColumnVisible('statute_accepted_at')
            ->callTableAction('approva', $application, ['chapter_id' => $chapter->id]);

        $user = User::where('email', 'mario.rossi@example.com')->firstOrFail();
        $this->assertEquals($application->statute_accepted_at, $user->statute_accepted_at);
        $this->assertSame($application->statute_version_id, $user->statute_version_id);

        Livewire::test(ListUsers::class)->assertTableColumnVisible('statute_accepted_at');
    }
}

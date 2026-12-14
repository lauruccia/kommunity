<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Chapters\ChapterResource;
use App\Filament\Resources\Cities\CityResource;
use App\Filament\Resources\CompanyInterestTypes\CompanyInterestTypeResource;
use App\Filament\Resources\FeatureFlags\FeatureFlagResource;
use App\Filament\Resources\ForumThreads\ForumThreadResource;
use App\Filament\Resources\MemberProfiles\MemberProfileResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Professions\ProfessionResource;
use App\Filament\Resources\Regions\RegionResource;
use App\Filament\Resources\Sectors\SectorResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use App\Filament\Resources\Users\Pages\ListUsers;
use Filament\Actions\DeleteBulkAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<class-string> */
    private array $adminOnlyResources = [
        PageResource::class,
        MemberProfileResource::class,
        ChapterResource::class,
        FeatureFlagResource::class,
        CategoryResource::class,
        ProfessionResource::class,
        SectorResource::class,
        RegionResource::class,
        CityResource::class,
        CompanyInterestTypeResource::class,
        ForumThreadResource::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super-admin', 'admin-community', 'leader-capitolo', 'membro'] as $role) {
            Role::findOrCreate($role);
        }
        foreach (['gestire-utenti', 'gestire-capitoli', 'assegnare-ruoli'] as $permission) {
            Permission::findOrCreate($permission);
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    public function test_leader_capitolo_cannot_open_admin_only_resources(): void
    {
        $this->actingAs($this->userWithRole('leader-capitolo'));

        foreach ($this->adminOnlyResources as $resource) {
            $this->assertFalse($resource::canViewAny(), $resource . ' visibile a leader-capitolo');
            $this->get($resource::getUrl('index'))->assertForbidden();
        }
    }

    public function test_admin_community_can_still_see_admin_resources(): void
    {
        $this->actingAs($this->userWithRole('admin-community'));

        foreach ($this->adminOnlyResources as $resource) {
            $this->assertTrue($resource::canViewAny(), $resource . ' non visibile ad admin-community');
        }
    }

    public function test_permission_grants_access_to_matching_resource_only(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->givePermissionTo('gestire-capitoli');
        $this->actingAs($user);

        $this->assertTrue(ChapterResource::canViewAny());
        $this->assertFalse(PageResource::canViewAny());
        $this->assertFalse(MemberProfileResource::canViewAny());
    }

    public function test_non_super_admin_cannot_assign_or_edit_super_admin(): void
    {
        $admin = $this->userWithRole('admin-community');
        $admin->givePermissionTo('assegnare-ruoli');
        $superAdmin = $this->userWithRole('super-admin');
        $member = $this->userWithRole('membro');
        $this->actingAs($admin);

        $roles = UserResource::assignableRolesQuery(Role::query())->pluck('name')->all();
        $this->assertNotContains('super-admin', $roles);
        $this->assertContains('admin-community', $roles);

        $this->assertFalse(UserResource::canEdit($superAdmin));
        $this->assertFalse(UserResource::canDelete($superAdmin));
        $this->assertTrue(UserResource::canEdit($member));
    }

    public function test_bulk_delete_skips_super_admin_for_admin_community(): void
    {
        $admin = $this->userWithRole('admin-community');
        $superAdmin = $this->userWithRole('super-admin');
        $member = $this->userWithRole('membro');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListUsers::class)
            ->callTableBulkAction(DeleteBulkAction::class, [$superAdmin, $member]);

        $this->assertModelExists($superAdmin);
        $this->assertModelMissing($member);
    }

    public function test_super_admin_keeps_full_role_list(): void
    {
        $this->actingAs($this->userWithRole('super-admin'));
        $other = $this->userWithRole('super-admin');

        $roles = UserResource::assignableRolesQuery(Role::query())->pluck('name')->all();
        $this->assertContains('super-admin', $roles);
        $this->assertTrue(UserResource::canEdit($other));
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => 'nessuno@example.com'])->assertStatus(302);
        }

        $this->post('/forgot-password', ['email' => 'nessuno@example.com'])->assertStatus(429);
    }

    public function test_newsletter_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/newsletter', ['email' => "test{$i}@example.com"]);
        }

        $this->post('/newsletter', ['email' => 'altro@example.com'])->assertStatus(429);
    }

    public function test_member_search_escapes_html(): void
    {
        $view = file_get_contents(resource_path('views/one-to-ones/index.blade.php'));

        $this->assertStringNotContainsString('${m.name}', $view);
        $this->assertStringNotContainsString('${m.email', $view);
        $this->assertStringContainsString('${esc(m.name)}', $view);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Models\Chapter;
use App\Models\MembershipApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Dati comuni ai test della Gestione Pianeta. */
abstract class PlanetAdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected Chapter $planet;
    protected Chapter $other;
    protected User $leader;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        $this->planet = Chapter::query()->create(['name' => 'Pianeta Milano', 'slug' => 'milano', 'is_active' => true]);
        $this->other = Chapter::query()->create(['name' => 'Pianeta Roma', 'slug' => 'roma', 'is_active' => true]);
        $this->leader = $this->member('Leo Leader', $this->planet);
        DB::table('chapter_leaders')->insert(['chapter_id' => $this->planet->id, 'user_id' => $this->leader->id]);
        $this->admin = $this->member('Ada Admin');
        $this->admin->assignRole(Role::findOrCreate('super-admin'));
        Notification::fake();
    }

    protected function member(string $name, ?Chapter $planet = null): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->memberProfile->forceFill([
            'is_active' => true, 'onboarding_completed' => true, 'status' => MemberProfileStatus::Active,
            'active_chapter_id' => $planet?->id,
        ])->saveQuietly();
        if ($planet) {
            DB::table('chapter_members')->insert(['chapter_id' => $planet->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        }

        return $user->fresh();
    }

    protected function permissions(array $permissions): void
    {
        DB::table('chapter_leaders')->where('user_id', $this->leader->id)->update(['permissions' => json_encode($permissions)]);
    }

    protected function application(?Chapter $planet = null): MembershipApplication
    {
        return MembershipApplication::query()->create([
            'source' => 'home', 'chapter_id' => ($planet ?? $this->planet)->id, 'name' => 'Carla Candidata',
            'email' => 'carla@example.com', 'phone' => '+39 333 1234567', 'applicant_type' => 'privato',
            'profession' => 'Architetta', 'locale' => 'it', 'status' => 'pending',
        ]);
    }
}

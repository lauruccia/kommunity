<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Le pagine del pannello admin si aprono senza errori. */
class AdminPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('super-admin', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super-admin');
        $this->actingAs($this->admin);
    }

    public function test_every_list_and_create_page_opens(): void
    {
        $errors = [];
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            foreach (array_intersect(['index', 'create'], array_keys($resource::getPages())) as $page) {
                $response = $this->get($resource::getUrl($page, panel: 'admin'));
                if ($response->getStatusCode() >= 500) {
                    $errors[] = class_basename($resource).' '.$page.': '.$response->exception?->getMessage();
                }
            }
        }
        $this->assertSame([], $errors);
    }

    public function test_availability_pages_open_with_every_kind_of_slot(): void
    {
        foreach ([1, 7] as $day) {
            foreach (['online', 'in_person'] as $mode) {
                $slot = AvailabilitySlot::query()->create([
                    'user_id' => $this->admin->id, 'weekday' => $day, 'starts_at' => '09:00', 'ends_at' => '12:00',
                    'timezone' => 'Europe/Rome', 'meeting_mode' => $mode, 'is_active' => true,
                ]);
            }
        }

        $this->get('/admin/availability-slots')->assertOk()->assertSee('Domenica');
        $this->get('/admin/availability-slots/'.$slot->id.'/edit')->assertOk();
    }

    public function test_slots_stay_protected_outside_the_admin_roles(): void
    {
        $slot = AvailabilitySlot::query()->create([
            'user_id' => $this->admin->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00', 'meeting_mode' => 'online',
        ]);
        Role::findOrCreate('leader-capitolo', 'web');
        $leader = User::factory()->create();
        $leader->assignRole('leader-capitolo');
        $this->actingAs($leader);

        $this->get('/admin/availability-slots')->assertForbidden();
        $this->get('/admin/availability-slots/'.$slot->id.'/edit')->assertForbidden();
        $this->assertFalse($leader->can('deleteSlot', $slot));
        $this->assertTrue($this->admin->can('deleteSlot', $slot));
    }
}

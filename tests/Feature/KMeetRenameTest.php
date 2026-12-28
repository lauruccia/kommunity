<?php

namespace Tests\Feature;

use App\Models\FeatureFlag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Il servizio K-Match si chiama K-Meet. */
class KMeetRenameTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_links_lead_to_the_new_address(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertStringEndsWith('/k-meet/rete', route('kmatch.network'));
        $this->get('/k-match')->assertRedirect('/k-meet');
        $this->get('/k-match/12')->assertRedirect('/k-meet/12');
        $this->get('/k-match/rete?livello=2')->assertRedirect('/k-meet/rete?livello=2');
        // 307: un modulo aperto prima del cambio viene inviato lo stesso
        $this->post('/k-match/pausa')->assertStatus(307)->assertRedirect('/k-meet/pausa');
    }

    public function test_old_name_is_gone_from_texts_and_flags(): void
    {
        foreach ([lang_path(), resource_path('views'), app_path()] as $dir) {
            foreach (File::allFiles($dir) as $file) {
                $this->assertStringNotContainsStringIgnoringCase('k-match', $file->getContents(), $file->getPathname());
            }
        }

        $this->assertSame(0, FeatureFlag::query()->where('name', 'like', '%K-Match%')->orWhere('description', 'like', '%K-Match%')->count());
        $this->assertTrue(FeatureFlag::query()->where('name', 'like', '%K-Meet%')->exists());
    }
}

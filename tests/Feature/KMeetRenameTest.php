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

    /** "match" non deve comparire da solo nei testi per membri e admin. */
    public function test_the_word_match_is_gone_from_visible_texts(): void
    {
        foreach (['it', 'en'] as $locale) {
            foreach (File::files(lang_path($locale)) as $file) {
                if (in_array($file->getFilename(), ['validation.php', 'auth.php'], true)) {
                    continue; // "does not match" dei moduli: inglese comune
                }
                foreach (\Illuminate\Support\Arr::dot(require $file->getPathname()) as $key => $text) {
                    $this->assertDoesNotMatchRegularExpression('/\bmatch(es)?\b/i', (string) $text, "{$locale}/{$file->getFilename()} {$key}");
                }
            }
        }

        foreach (File::allFiles(app_path()) as $file) {
            foreach (token_get_all($file->getContents()) as $token) {
                if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && $token[1] !== "'Business matching'"
                    && (str_contains(trim($token[1]), ' ') || str_contains($token[1], 'Match'))) {
                    $this->assertDoesNotMatchRegularExpression('/(?<![\w\-$>.\/])match(es|ing)?(?![\w\-(\/])/i', $token[1], $file->getPathname());
                }
            }
        }

        $this->assertSame(0, FeatureFlag::query()->where('name', 'like', '% match%')->orWhere('description', 'like', '% match%')->count());
    }
}

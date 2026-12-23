<?php

namespace App\Services\KMatch;

use App\Models\CompanyInterestType;
use App\Models\MemberProfile;
use App\Models\Profession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * "Applica i consigli": l'AI riscrive i testi del profilo seguendo i consigli del coach
 * e propone voci da aggiungere a "Chi vuoi incontrare" e "Clienti tipo" (solo voci esistenti).
 * La proposta resta in cache finché la persona la conferma dall'anteprima;
 * prima di salvare si tiene una copia dei testi per poter tornare indietro.
 */
class KMatchProfileApplier
{
    public const FIELDS = [
        'short_bio'        => 500,
        'bio'              => 3000,
        'services'         => 3000,
        'skills'           => 2000,
        'networking_goals' => 2000,
    ];

    public ?string $lastError = null;

    public function __construct(private KMatchProfileCoach $coach)
    {
    }

    /**
     * @param array{tips:array<int,string>, intro:?string} $review
     * @return array{texts:array<string,string>, seeking:array<int,int>, clients:array<int,int>}|null
     */
    public function propose(MemberProfile $p, array $review, string $locale = 'it'): ?array
    {
        if (! $this->coach->aiConfigured()) {
            $this->lastError = 'OPENAI_API_KEY mancante';

            return null;
        }

        $p->loadMissing(['user', 'professions', 'professionsOfInterest', 'companyInterestTypes', 'city']);

        $professions = Profession::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id');
        $clientTypes = CompanyInterestType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id');

        $current = collect(array_keys(self::FIELDS))->mapWithKeys(fn ($f) => [$f => (string) $p->{$f}])->all();

        $input = json_encode([
            'professioni'           => $p->professions->pluck('name')->all(),
            'azienda'               => $p->company_name,
            'citta'                 => $p->city?->name,
            'testi_attuali'         => $current,
            'chi_cerca_attuale'     => Profession::soughtNames($p->professionsOfInterest),
            'clienti_tipo_attuali'  => $p->companyInterestTypes->pluck('name')->all(),
            'consigli_da_applicare' => $review['tips'] ?? [],
            'frase_presentazione'   => $review['intro'] ?? null,
            'professioni_disponibili' => $professions->values()->all(),
            'clienti_tipo_disponibili' => $clientTypes->values()->all(),
            'limiti_caratteri'      => self::FIELDS,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $language = $locale === 'en' ? 'English' : 'italiano';
        $instructions = <<<PROMPT
Sei il coach di K-Match. Applica i consigli ricevuti al profilo professionale della persona.
Riscrivi i testi (short_bio, bio, services, skills, networking_goals) seguendo i consigli, partendo dai testi attuali.
Regole: non inventare numeri, anni di esperienza, clienti, certificazioni o risultati che non sono già nei testi o nel contesto.
Se un consiglio chiede un dato che non conosci (es. un numero), riformula senza inventarlo.
Tono professionale e concreto, niente superlativi vuoti, niente emoji. Mantieni la persona grammaticale dei testi attuali.
Rispetta i limiti di caratteri. Se un testo va già bene, restituiscilo uguale.
In "seeking" scegli al massimo 5 voci SOLO da professioni_disponibili (scritte identiche) da aggiungere a chi cerca, coerenti con i consigli; non ripetere quelle attuali.
In "clients" scegli al massimo 4 voci SOLO da clienti_tipo_disponibili (scritte identiche); non ripetere quelle attuali.
Scrivi in {$language}.
Rispondi SOLO con JSON valido: {"short_bio":"...","bio":"...","services":"...","skills":"...","networking_goals":"...","seeking":["..."],"clients":["..."]}
PROMPT;

        $model = (string) config('services.openai.model', 'gemini-2.5-flash');
        $key = (string) config('services.openai.api_key');
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . $key;
        $timeout = max(20, min(55, (int) config('services.openai.timeout', 45)));
        if (function_exists('set_time_limit')) {
            @set_time_limit($timeout + 20);
        }

        try {
            $response = Http::acceptJson()->asJson()->connectTimeout(10)->timeout($timeout)->post($endpoint, [
                'systemInstruction' => ['parts' => [['text' => $instructions]]],
                'contents'          => [['parts' => [['text' => $input]]]],
                'generationConfig'  => ['responseMimeType' => 'application/json', 'temperature' => 0.3],
            ]);

            if (! $response->successful()) {
                $this->lastError = 'HTTP ' . $response->status() . ': ' . Str::limit(strip_tags($response->body()), 300);
                Log::error('K-Match applica consigli: risposta AI non valida', ['status' => $response->status(), 'body' => Str::limit($response->body(), 600)]);

                return null;
            }

            $data = $this->coach->parseAiJson($response->json());
            if (! is_array($data)) {
                $this->lastError = 'Risposta non leggibile: ' . Str::limit($response->body(), 300);
                Log::error('K-Match applica consigli: JSON AI non leggibile', ['body' => Str::limit($response->body(), 600)]);

                return null;
            }
        } catch (\Throwable $e) {
            $this->lastError = str_replace($key ?: '§', '***', $e->getMessage());
            Log::error('K-Match applica consigli: AI non disponibile', ['error' => $this->lastError]);

            return null;
        }

        $texts = [];
        foreach (self::FIELDS as $field => $limit) {
            $value = trim(strip_tags((string) ($data[$field] ?? '')));
            if ($value !== '' && $value !== trim((string) $p->{$field})) {
                $texts[$field] = Str::limit($value, $limit, '');
            }
        }

        $pick = function ($names, $catalog, $already, int $max): array {
            $byName = collect($catalog)->mapWithKeys(fn ($name, $id) => [mb_strtolower(trim($name)) => (int) $id]);

            return collect(is_array($names) ? $names : [])
                ->map(fn ($n) => $byName[mb_strtolower(trim((string) $n))] ?? null)
                ->filter()->unique()->reject(fn ($id) => in_array($id, $already, true))
                ->take($max)->values()->all();
        };

        $proposal = [
            'texts'   => $texts,
            'seeking' => $pick($data['seeking'] ?? [], $professions, $p->professionsOfInterest->pluck('id')->map(fn ($v) => (int) $v)->all(), 5),
            'clients' => $pick($data['clients'] ?? [], $clientTypes, $p->companyInterestTypes->pluck('id')->map(fn ($v) => (int) $v)->all(), 4),
        ];

        if ($proposal['texts'] === [] && $proposal['seeking'] === [] && $proposal['clients'] === []) {
            $this->lastError = 'Nessuna modifica proposta';

            return null;
        }

        Cache::put($this->proposalKey($p->user_id), $proposal, now()->addHours(2));

        return $proposal;
    }

    public function proposal(int $userId): ?array
    {
        return Cache::get($this->proposalKey($userId));
    }

    /**
     * Salva le voci scelte. $texts = campi da applicare, $seeking/$clients = id da aggiungere.
     *
     * @param array<int,string> $texts
     * @param array<int,int> $seeking
     * @param array<int,int> $clients
     */
    public function apply(MemberProfile $p, array $texts, array $seeking, array $clients): bool
    {
        $proposal = $this->proposal($p->user_id);
        if (! $proposal) {
            return false;
        }

        $texts = array_values(array_intersect($texts, array_keys($proposal['texts'])));
        $seeking = array_values(array_intersect(array_map('intval', $seeking), $proposal['seeking']));
        $clients = array_values(array_intersect(array_map('intval', $clients), $proposal['clients']));

        if ($texts === [] && $seeking === [] && $clients === []) {
            return false;
        }

        $p->loadMissing(['professionsOfInterest', 'companyInterestTypes', 'user.memberOnepage']);

        Cache::put($this->backupKey($p->user_id), [
            'texts'   => collect(array_keys(self::FIELDS))->mapWithKeys(fn ($f) => [$f => $p->{$f}])->all(),
            'seeking' => $p->professionsOfInterest->pluck('id')->map(fn ($v) => (int) $v)->all(),
            'clients' => $p->companyInterestTypes->pluck('id')->map(fn ($v) => (int) $v)->all(),
            'at'      => now()->toIso8601String(),
        ], now()->addDays(30));

        DB::transaction(function () use ($p, $proposal, $texts, $seeking, $clients) {
            $updates = Arr::only($proposal['texts'], $texts);
            if ($updates) {
                $p->forceFill($updates)->save();
                $this->syncOnepage($p);
            } else {
                $p->touch();
            }
            if ($seeking) {
                $p->professionsOfInterest()->syncWithoutDetaching($seeking);
            }
            if ($clients) {
                $p->companyInterestTypes()->syncWithoutDetaching($clients);
            }
        });

        Cache::forget($this->proposalKey($p->user_id));

        return true;
    }

    public function backup(int $userId): ?array
    {
        return Cache::get($this->backupKey($userId));
    }

    /** Ripristina testi e voci com'erano prima dell'ultima applicazione. */
    public function restore(MemberProfile $p): bool
    {
        $backup = $this->backup($p->user_id);
        if (! $backup) {
            return false;
        }

        DB::transaction(function () use ($p, $backup) {
            $p->forceFill(Arr::only($backup['texts'], array_keys(self::FIELDS)))->save();
            $p->professionsOfInterest()->sync($backup['seeking'] ?? []);
            $p->companyInterestTypes()->sync($backup['clients'] ?? []);
            $this->syncOnepage($p);
        });

        Cache::forget($this->backupKey($p->user_id));

        return true;
    }

    /** La pagina pubblica mostra bio breve, bio e servizi: stessi campi che allinea il salvataggio del profilo. */
    private function syncOnepage(MemberProfile $p): void
    {
        $onepage = $p->user?->memberOnepage;
        $onepage?->update([
            'intro_text'    => $p->short_bio,
            'about_text'    => $p->bio,
            'services_text' => $p->services,
        ]);
    }

    private function proposalKey(int $userId): string
    {
        return 'kmatch_apply_proposal:' . $userId;
    }

    private function backupKey(int $userId): string
    {
        return 'kmatch_apply_backup:' . $userId;
    }
}

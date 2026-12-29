<?php

namespace App\Services\KMatch;

use App\Models\MemberProfile;
use App\Models\Profession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Guida K-Meet: controlla quanto il profilo è pronto per i match
 * (lista di controllo a regole, 0-100) e, se Gemini è configurato,
 * chiede all'AI consigli concreti per ricevere match migliori.
 */
class KMatchProfileCoach
{
    /** Voce => peso (somma 100). */
    public const ITEMS = [
        'avatar'      => 10,
        'short_bio'   => 10,
        'bio'         => 10,
        'services'    => 15,
        'professions' => 10,
        'seeking'     => 15,
        'clients'     => 10,
        'city'        => 5,
        'goals'       => 10,
        'slots'       => 5,
    ];

    /**
     * @return array{score:int, items:array<string,bool>, missing:array<int,string>}
     */
    public function checklist(MemberProfile $p): array
    {
        $p->loadMissing(['professions', 'professionsOfInterest', 'companyInterestTypes', 'availabilitySlots']);
        $len = fn ($v) => mb_strlen(trim(strip_tags((string) $v)));

        $items = [
            'avatar'      => filled($p->avatar),
            'short_bio'   => $len($p->short_bio) >= 80,
            'bio'         => $len($p->bio) >= 300,
            'services'    => $len($p->services) >= 100,
            'professions' => $p->professions->isNotEmpty(),
            'seeking'     => $p->professionsOfInterest->count() >= 2,
            'clients'     => $p->companyInterestTypes->isNotEmpty(),
            'city'        => filled($p->city_id),
            'goals'       => $len($p->networking_goals) >= 80,
            'slots'       => $p->availabilitySlots->where('is_active', true)->isNotEmpty(),
        ];

        $score = 0;
        foreach ($items as $key => $done) {
            $score += $done ? self::ITEMS[$key] : 0;
        }

        return [
            'score'   => $score,
            'items'   => $items,
            'missing' => array_keys(array_filter($items, fn ($d) => ! $d)),
        ];
    }

    /** Motivo dell'ultimo errore AI (mostrato solo agli admin). */
    public ?string $lastError = null;

    public function aiConfigured(): bool
    {
        return filled(config('services.openai.api_key'));
    }

    /** Consigli già calcolati per la versione attuale del profilo (null = da chiedere). */
    public function cachedReview(MemberProfile $p): ?array
    {
        return Cache::get($this->cacheKey($p));
    }

    /**
     * @return array{tips:array<int,string>, intro:?string}|null  null se l'AI non risponde
     */
    public function aiReview(MemberProfile $p, string $locale = 'it'): ?array
    {
        if (! $this->aiConfigured()) {
            $this->lastError = 'OPENAI_API_KEY mancante';

            return null;
        }

        if ($cached = $this->cachedReview($p)) {
            return $cached;
        }

        $p->loadMissing(['user', 'professions', 'professionsOfInterest', 'companyInterestTypes', 'city', 'sector']);
        $check = $this->checklist($p);

        $input = json_encode([
            'professioni'           => $p->professions->pluck('name')->all(),
            'azienda'               => $p->company_name,
            'citta'                 => $p->city?->name,
            'settore'               => $p->sector?->name,
            'chi_cerca'             => Profession::soughtNames($p->professionsOfInterest),
            'tipi_di_cliente'       => $p->companyInterestTypes->pluck('name')->all(),
            'bio_breve'             => Str::limit(strip_tags((string) $p->short_bio), 600),
            'bio'                   => Str::limit(strip_tags((string) $p->bio), 2000),
            'servizi'               => Str::limit(strip_tags((string) $p->services), 1500),
            'competenze'            => Str::limit(strip_tags((string) $p->skills), 800),
            'obiettivi_networking'  => Str::limit(strip_tags((string) $p->networking_goals), 800),
            'voci_mancanti'         => $check['missing'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $language = $locale === 'en' ? 'English' : 'italiano';
        $instructions = <<<PROMPT
Sei il coach di K-Meet, il sistema che presenta ogni settimana due professionisti complementari della community Kommunity.
K-Meet funziona incrociando cosa offre una persona (servizi, bio) con chi cerca l'altra (professioni cercate, tipi di cliente, obiettivi).
Leggi il profilo e dai al massimo 5 consigli concreti e specifici per ricevere K-Meet migliori. Ogni consiglio: una frase, cosa scrivere o aggiungere e perché.
Le persone presentate si chiamano "K-Meet": non usare mai la parola "match".
Priorità: chiarire il problema che risolve e per chi, il cliente ideale (settore, dimensione, problema), le professioni da cui può ricevere o a cui può dare clienti, obiettivi di networking misurabili.
Non inventare fatti sulla persona. Niente complimenti generici.
Poi scrivi "intro": una frase di presentazione (max 200 caratteri) che la persona potrebbe usare, basata solo sui dati presenti.
Scrivi in {$language}.
Rispondi SOLO con JSON valido: {"tips": ["..."], "intro": "..."}
PROMPT;

        $model = (string) config('services.openai.model', 'gemini-2.0-flash');
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model
            . ':generateContent?key=' . config('services.openai.api_key');

        // La pagina aspetta la risposta: margine sul tempo massimo di PHP (spesso 30 s su cPanel).
        $timeout = max(20, min(55, (int) config('services.openai.timeout', 45)));
        if (function_exists('set_time_limit')) {
            @set_time_limit($timeout + 20);
        }

        try {
            $response = Http::acceptJson()->asJson()
                ->connectTimeout(10)
                ->timeout($timeout)
                ->post($endpoint, [
                    'systemInstruction' => ['parts' => [['text' => $instructions]]],
                    'contents'          => [['parts' => [['text' => $input]]]],
                    'generationConfig'  => ['responseMimeType' => 'application/json', 'temperature' => 0.4],
                ]);

            if (! $response->successful()) {
                $this->lastError = 'HTTP ' . $response->status() . ': ' . Str::limit(strip_tags($response->body()), 300);
                Log::error('K-Meet coach: risposta AI non valida', [
                    'status' => $response->status(),
                    'model'  => $model,
                    'body'   => Str::limit($response->body(), 600),
                ]);

                return null;
            }

            $data = $this->parseAiJson($response->json());
            $tips = is_array($data) ? ($data['tips'] ?? $data['consigli'] ?? (array_is_list($data) ? $data : null)) : null;

            if (! is_array($tips) || $tips === []) {
                $this->lastError = 'Risposta non leggibile (' . (Arr::get($response->json() ?? [], 'candidates.0.finishReason') ?? '?') . '): ' . Str::limit($response->body(), 300);
                Log::error('K-Meet coach: JSON AI non leggibile', [
                    'model'  => $model,
                    'finish' => Arr::get($response->json() ?? [], 'candidates.0.finishReason'),
                    'body'   => Str::limit($response->body(), 600),
                ]);

                return null;
            }

            $review = [
                'tips'  => array_values(array_slice(array_filter(array_map(
                    fn ($t) => Str::limit(trim(strip_tags(is_array($t) ? implode(' ', array_map('strval', Arr::flatten($t))) : (string) $t)), 400), $tips
                )), 0, 5)),
                'intro' => is_string($data['intro'] ?? null) && filled($data['intro']) ? Str::limit(trim(strip_tags($data['intro'])), 240) : null,
            ];

            if ($review['tips'] === []) {
                return null;
            }

            Cache::put($this->cacheKey($p), $review, now()->addDay());

            return $review;
        } catch (\Throwable $e) {
            $this->lastError = str_replace((string) config('services.openai.api_key'), '***', $e->getMessage());
            Log::error('K-Meet coach: AI non disponibile', ['model' => $model, 'error' => $this->lastError]);

            return null;
        }
    }

    /**
     * Estrae il JSON dalla risposta Gemini: unisce tutte le parti di testo (salta i "pensieri"),
     * toglie eventuali ```json e prende il primo oggetto {...} se c'è testo intorno.
     */
    public function parseAiJson(?array $json): ?array
    {
        $text = collect(Arr::get($json ?? [], 'candidates.0.content.parts', []))
            ->reject(fn ($part) => ! empty($part['thought']))
            ->pluck('text')
            ->filter(fn ($t) => is_string($t))
            ->implode('');

        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)));
        if ($text === '') {
            return null;
        }

        $data = json_decode($text, true);
        if (! is_array($data)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $data = json_decode(substr($text, $start, $end - $start + 1), true);
            }
        }

        if (is_array($data) && array_is_list($data) && isset($data[0]) && is_array($data[0]) && isset($data[0]['tips'])) {
            $data = $data[0];
        }

        return is_array($data) ? $data : null;
    }

    private function cacheKey(MemberProfile $p): string
    {
        return 'kmatch_coach:' . $p->user_id . ':' . optional($p->updated_at)->timestamp . ':' . app()->getLocale();
    }
}

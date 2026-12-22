<?php

namespace App\Services;

use App\Models\MemberProfile;
use App\Models\OpportunityPost;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Ricerca "Chi può aiutarmi?" della directory.
 *
 * - La frase viene spezzata in parole significative ("chi fa siti per ristoranti"
 *   → "siti", "ristorant"): le parole corte e quelle comuni vengono ignorate,
 *   le parole lunghe perdono l'ultima lettera così "ristoranti" trova anche "ristorante".
 * - Ogni parola deve comparire in almeno un campo del membro: nome, azienda,
 *   descrizioni, servizi, competenze, obiettivi di networking, professione,
 *   categoria oppure un suo annuncio aperto nella bacheca del Pianeta.
 *   Se nessuno le ha tutte, il controller riprova con "almeno una" parola.
 * - "Più affini a me" usa lo stesso punteggio di K-Match (0-100).
 */
class DirectorySearch
{
    public const NEW_MEMBER_DAYS = 7;
    public const MAX_TERMS = 6;
    public const AFFINITY_CACHE_MINUTES = 30;

    private const STOPWORDS = [
        'chi', 'che', 'cosa', 'come', 'per', 'con', 'fra', 'tra', 'una', 'uno', 'gli', 'dei', 'del', 'della', 'delle',
        'degli', 'dello', 'nel', 'nella', 'nelle', 'negli', 'sul', 'sulla', 'alla', 'alle', 'agli', 'allo', 'dal',
        'dalla', 'dalle', 'mio', 'mia', 'miei', 'mie', 'suo', 'sua', 'cerco', 'cerca', 'cerchiamo', 'serve', 'servono',
        'qualcuno', 'qualcosa', 'fa', 'fai', 'fanno', 'sono', 'anche', 'molto', 'mi', 'ci', 'il', 'lo', 'la', 'le',
        'and', 'the', 'for', 'who', 'with', 'need', 'looking', 'someone',
    ];

    /** Particelle che fanno parte del cognome: "De Luca", "Della Valle", "La Rosa". */
    private const SURNAME_PARTICLES = [
        'de', 'di', 'da', 'del', 'dello', 'della', 'delle', 'dei', 'degli', 'dal', 'dalla', 'dalle', 'd',
        'la', 'lo', 'li', 'le', 'san', 'van', 'von', 'der', 'den', 'el',
    ];

    /**
     * Ordina i profili per cognome, poi per nome. Il nome completo è un campo solo,
     * scritto "Nome Cognome": il cognome è l'ultima parola, con le particelle che
     * la precedono ("Andrea Emilio Falcetta" → Falcetta, "Anna De Luca" → De Luca).
     *
     * @param  array<int,string>  $names  id => nome completo
     * @return array<int,int>  id in ordine
     */
    public static function sortBySurname(array $names, bool $descending = false): array
    {
        $keys = [];
        foreach ($names as $id => $name) {
            [$surname, $first] = self::surnameKey((string) $name);
            $keys[] = [$surname, $first, (int) $id];
        }
        usort($keys, fn (array $a, array $b) => $a <=> $b);
        $ids = array_column($keys, 2);

        return $descending ? array_reverse($ids) : $ids;
    }

    /** @return array{0:string,1:string} cognome e nome normalizzati per il confronto (senza accenti, spazi e maiuscole) */
    public static function surnameKey(string $name): array
    {
        $ascii = mb_strtolower(Str::ascii($name));
        $words = preg_split('/\s+/', $ascii, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_filter(array_map(fn (string $w) => preg_replace('/[^a-z0-9]/', '', $w), $words), fn (string $w) => $w !== ''));

        $start = max(0, count($words) - 1);
        while ($start > 1 && in_array($words[$start - 1], self::SURNAME_PARTICLES, true)) {
            $start--;
        }

        // Prefisso "_": confronto sempre tra testi, anche se il nome è fatto di cifre.
        return ['_' . implode('', array_slice($words, $start)), '_' . implode(' ', array_slice($words, 0, $start))];
    }

    /** @return array<int,string> parole da cercare (max 6) */
    public static function terms(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($words as $w) {
            if (mb_strlen($w) < 3 || in_array($w, self::STOPWORDS, true)) {
                continue;
            }
            // Radice semplice: "ristoranti" → "ristorant", "commercialista" → "commercialist".
            if (mb_strlen($w) >= 6 && preg_match('/[aeiou]$/u', $w)) {
                $w = mb_substr($w, 0, -1);
            }
            $out[$w] = true;
        }

        // Nessuna parola significativa (es. "IT"): cerca la frase così com'è.
        if ($out === [] && mb_strlen(trim($text)) >= 2) {
            return [mb_strtolower(trim($text))];
        }

        return array_slice(array_keys($out), 0, self::MAX_TERMS);
    }

    /** @param array<int,string> $terms */
    public static function apply(Builder $query, array $terms, bool $withBoard, ?int $planetId, bool $anyTerm = false): Builder
    {
        return $query->where(function (Builder $outer) use ($terms, $withBoard, $planetId, $anyTerm): void {
            foreach ($terms as $term) {
                $like = '%' . self::escapeLike($term) . '%';
                $clause = function (Builder $inner) use ($like, $withBoard, $planetId): void {
                    $inner
                        ->whereHas('user', fn (Builder $q) => $q->where('name', 'like', $like))
                        ->orWhere('member_profiles.company_name', 'like', $like)
                        ->orWhere('member_profiles.short_bio', 'like', $like)
                        ->orWhere('member_profiles.bio', 'like', $like)
                        ->orWhere('member_profiles.services', 'like', $like)
                        ->orWhere('member_profiles.skills', 'like', $like)
                        ->orWhere('member_profiles.networking_goals', 'like', $like)
                        ->orWhere('member_profiles.profession_other', 'like', $like)
                        ->orWhereHas('professions', fn (Builder $q) => $q->where('name', 'like', $like))
                        ->orWhereHas('categories', fn (Builder $q) => $q->where('name', 'like', $like));

                    if ($withBoard) {
                        $inner->orWhereExists(fn ($sub) => $sub
                            ->from('opportunity_posts')
                            ->whereColumn('opportunity_posts.user_id', 'member_profiles.user_id')
                            ->when($planetId, fn ($w) => $w->where('opportunity_posts.chapter_id', $planetId))
                            ->whereNull('opportunity_posts.closed_at')
                            ->where(fn ($w) => $w->whereNull('opportunity_posts.expires_at')->orWhere('opportunity_posts.expires_at', '>', now()))
                            ->where(fn ($w) => $w->where('opportunity_posts.title', 'like', $like)->orWhere('opportunity_posts.body', 'like', $like)));
                    }
                };

                $anyTerm ? $outer->orWhere($clause) : $outer->where($clause);
            }
        });
    }

    /**
     * Annunci aperti della bacheca del Pianeta che contengono almeno una parola.
     *
     * @param  array<int,string>  $terms
     */
    public static function boardPosts(array $terms, int $planetId, int $limit = 4): Collection
    {
        return OpportunityPost::query()
            ->open()
            ->where('chapter_id', $planetId)
            ->where(function (Builder $q) use ($terms): void {
                foreach ($terms as $term) {
                    $like = '%' . self::escapeLike($term) . '%';
                    $q->orWhere('title', 'like', $like)->orWhere('body', 'like', $like);
                }
            })
            ->with('user:id,name')
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Affinità K-Match tra chi guarda e i profili della directory.
     *
     * @param  array<int,int>  $profileIds  ordine di partenza (random stabile), usato a parità di punteggio
     * @return array<int,int>  profile_id => punteggio 0-100, dal più affine
     */
    public static function affinity(int $viewerId, array $profileIds): array
    {
        return array_map(fn (array $d) => $d['score'], self::affinityDetails($viewerId, $profileIds));
    }

    /**
     * Come affinity(), ma con il dettaglio dei punti per criterio, per spiegare
     * sulla card da dove arriva la percentuale.
     *
     * @param  array<int,int>  $profileIds
     * @return array<int,array{score:int,breakdown:array<string,int>}>  profile_id => dettaglio, dal più affine
     */
    public static function affinityDetails(int $viewerId, array $profileIds): array
    {
        if ($profileIds === []) {
            return [];
        }

        // v2: calcolo ricalibrato (dicembre 2026), la chiave nuova evita valori vecchi in cache.
        // I pesi sono nella chiave: se l'admin li cambia, le percentuali si ricalcolano subito.
        $key = 'directory.affinity.v2.' . $viewerId . '.' . md5(implode(',', $profileIds) . '|' . json_encode(app(KMatchScorer::class)->weights()));

        return Cache::remember($key, now()->addMinutes(self::AFFINITY_CACHE_MINUTES), function () use ($viewerId, $profileIds): array {
            $userByProfile = MemberProfile::query()->whereIn('id', $profileIds)->pluck('user_id', 'id')
                ->map(fn ($v) => (int) $v)->all();

            $service = app(KMatchService::class);
            $scorer = app(KMatchScorer::class);
            $snapshots = $service->snapshots($service->settings(), array_values(array_unique(array_merge([$viewerId], $userByProfile))), true);
            $me = $snapshots[$viewerId] ?? null;

            $scores = [];
            foreach ($profileIds as $pos => $profileId) {
                $uid = $userByProfile[$profileId] ?? null;
                $score = -1; // senza dati o sé stessi: in fondo
                $breakdown = [];
                if ($me && $uid && $uid !== $viewerId && isset($snapshots[$uid])) {
                    $result = $service->applyGoal($me, $snapshots[$uid], $scorer->score($me, $snapshots[$uid]));
                    $score = (int) $result['score'];
                    $breakdown = array_filter(array_map('intval', $result['breakdown']));
                }
                $scores[] = [$profileId, $score, $pos, $breakdown];
            }

            usort($scores, fn ($x, $y) => [$y[1], $x[2]] <=> [$x[1], $y[2]]);

            $out = [];
            foreach ($scores as [$profileId, $score, , $breakdown]) {
                $out[(int) $profileId] = ['score' => max(0, $score), 'breakdown' => $breakdown];
            }

            return $out;
        });
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}

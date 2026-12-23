<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profession extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description', 'is_active', 'parent_id', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_active'  => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    // ── Gerarchia ────────────────────────────────────────────────────────────

    /** Professione padre (null se è radice) */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Profession::class, 'parent_id');
    }

    /** Sotto-professioni dirette */
    public function children(): HasMany
    {
        return $this->hasMany(Profession::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /** Sotto-professioni attive */
    public function activeChildren(): HasMany
    {
        return $this->hasMany(Profession::class, 'parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /** Solo le professioni radice (senza padre) */
    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    /** Scope per professioni attive */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Restituisce l'etichetta con indentazione per dropdown gerarchici.
     * Es. "── Consulente marketing" se ha un padre.
     */
    public function getLabelAttribute(): string
    {
        $prefix = $this->parent_id ? '── ' : '';
        return $prefix . $this->name;
    }

    /**
     * Genera un elenco piatto ordinato gerarchicamente per Select dropdowns.
     * Radici → figli → nipoti, con prefissi di indentazione.
     */
    public static function flatTree(): \Illuminate\Support\Collection
    {
        $all = static::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        $result = collect();

        $roots = $all->whereNull('parent_id')->values();

        foreach ($roots as $root) {
            $result->push(['id' => $root->id, 'label' => $root->name, 'depth' => 0]);
            static::flatTreeWalk($all, $root->id, 1, $result);
        }

        return $result;
    }

    private static function flatTreeWalk(
        \Illuminate\Support\Collection $all,
        int $parentId,
        int $depth,
        \Illuminate\Support\Collection &$result
    ): void {
        $prefix = str_repeat('── ', $depth);
        $children = $all->where('parent_id', $parentId)->values();

        foreach ($children as $child) {
            $result->push(['id' => $child->id, 'label' => $prefix . $child->name, 'depth' => $depth]);
            static::flatTreeWalk($all, $child->id, $depth + 1, $result);
        }
    }

    // ── Helper selezione multipla ─────────────────────────────────────────────

    /**
     * Espande un elenco di ID includendo tutti gli antenati gerarchici.
     * Es. selezionando "Sviluppatore software" viene incluso anche il padre
     * "Programmazione / Sviluppo software" (fino alla radice).
     *
     * @param  array<int|string>  $ids
     * @return array<int>
     */
    public static function expandWithAncestors(array $ids): array
    {
        return collect($ids)
            ->filter()
            ->map(fn ($v) => (int) $v)
            ->flatMap(function (int $id): array {
                $result = [$id];
                $prof = static::find($id);
                while ($prof?->parent_id) {
                    $result[] = (int) $prof->parent_id;
                    $prof = static::find($prof->parent_id);
                }
                return $result;
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Inverso di expandWithAncestors(): rimuove dall'elenco gli ID che sono
     * antenati di altri ID selezionati (cioè i padri auto-inclusi al salvataggio).
     * Usato per pre-selezionare nei form solo le scelte effettive dell'utente,
     * così il limite max 3 non viene falsato dai padri gerarchici.
     *
     * @param  array<int|string>  $ids
     * @return array<int>
     */
    public static function stripAncestors(array $ids): array
    {
        $ids = collect($ids)->filter()->map(fn ($v) => (int) $v)->unique()->values();

        // I padri auto-inclusi coprono sempre l'intera catena, quindi basta
        // escludere gli ID che risultano parent_id di un altro ID selezionato.
        $parentIds = static::query()
            ->whereKey($ids->all())
            ->pluck('parent_id')
            ->filter()
            ->map(fn ($v) => (int) $v)
            ->all();

        return $ids->reject(fn (int $id) => in_array($id, $parentIds, true))->values()->all();
    }

    /** Da questa quota di professioni attive in su, chi le sceglie "cerca chiunque". */
    public const OPEN_TO_ALL_SHARE = 0.8;

    /** Quante professioni attive servono perché una scelta conti come "tutte" (null = elenco troppo corto). */
    public static function openToAllThreshold(int $activeCount): ?int
    {
        return $activeCount >= 10 ? (int) ceil($activeCount * self::OPEN_TO_ALL_SHARE) : null;
    }

    /**
     * Nomi delle professioni cercate per i testi AI: un elenco completo diventa una voce sola.
     *
     * @param  \Illuminate\Support\Collection<int,Profession>  $sought
     * @return array<int,string>
     */
    public static function soughtNames(\Illuminate\Support\Collection $sought): array
    {
        $threshold = static::openToAllThreshold(static::query()->active()->count());

        return $threshold !== null && $sought->where('is_active', true)->count() >= $threshold
            ? ['tutte le professioni']
            : $sought->pluck('name')->all();
    }

    // ── Filtro della directory ────────────────────────────────────────────────

    /** Nome per i confronti: senza spazi ai lati e in minuscolo. */
    public static function normalizeName(?string $name): string
    {
        return mb_strtolower(trim((string) $name));
    }

    /** ID di tutte le voci con questo nome, comprese quelle doppie o disattivate. @return array<int> */
    public static function idsNamed(string $name): array
    {
        return static::query()->pluck('name', 'id')
            ->filter(fn ($n) => static::normalizeName($n) === static::normalizeName($name))
            ->keys()->all();
    }

    /**
     * Professioni attive usate da almeno uno di questi profili, una voce per nome.
     * Stesso criterio di MemberProfile::scopeWithProfession().
     *
     * @param  array<int>  $profileIds
     * @return \Illuminate\Support\Collection<int,Profession>
     */
    public static function usedByProfiles(array $profileIds): \Illuminate\Support\Collection
    {
        $all = static::query()->orderBy('name')->get();
        $used = MemberProfile::query()
            ->whereIn('id', $profileIds)
            ->with('professions:id')
            ->get(['id', 'profession_id', 'profession_other'])
            ->flatMap(function (MemberProfile $p) use ($all) {
                $ids = $p->professions->pluck('id')->push($p->profession_id)->filter();

                return $ids->isEmpty()
                    ? [static::normalizeName($p->profession_other)]
                    : $all->whereIn('id', $ids->all())->map(fn (self $x) => static::normalizeName($x->name));
            })
            ->flip();

        return $all->filter(fn (self $p) => $p->is_active && $used->has(static::normalizeName($p->name)))
            ->unique(fn (self $p) => static::normalizeName($p->name))
            ->values();
    }

    // ── Relazioni verso profili ───────────────────────────────────────────────

    /** Relazione legacy (singola professione) */
    public function memberProfilesSingle(): HasMany
    {
        return $this->hasMany(MemberProfile::class);
    }

    /** Nuova relazione M2M (professioni multiple per membro) */
    public function memberProfiles(): BelongsToMany
    {
        return $this->belongsToMany(MemberProfile::class, 'member_profile_profession');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Chapter extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'city_id',
        'leader_id',
        'cover_image',
        'max_members',
        'max_members_per_profession',
        'enforce_profession_limit',
        'is_active',
        'is_invite_only',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_invite_only' => 'boolean',
            'enforce_profession_limit' => 'boolean',
            'max_members_per_profession' => 'integer',
            'max_members' => 'integer',
        ];
    }

    /** Il Pianeta ha raggiunto il numero massimo di membri? (max_members vuoto = nessun limite) */
    public function isFull(): bool
    {
        return $this->max_members !== null && $this->activeMembers()->count() >= $this->max_members;
    }

    public function hasActiveMember(int $userId): bool
    {
        return $this->activeMembers()->where('users.id', $userId)->exists();
    }

    /** "28 / 30" con il limite, "28" senza. */
    public function occupancyLabel(): string
    {
        $count = $this->activeMembers()->count();

        return $this->max_members !== null ? $count.' / '.$this->max_members : (string) $count;
    }

    /**
     * Conta i posti disponibili per una specifica professione in questo Pianeta.
     * Ritorna null se non c'è limite (max_members_per_profession = 0).
     */
    public function availableSlotsForProfession(int $professionId): int
    {
        $assigned = MemberProfile::query()
            ->where('active_chapter_id', $this->id)
            ->where('profession_id', $professionId)
            ->count();

        return max(0, $this->max_members_per_profession - $assigned);
    }

    /**
     * Prossima posizione in lista d'attesa per questo Pianeta.
     */
    public function nextWaitlistPosition(): int
    {
        $max = \DB::table('chapter_join_requests')
            ->where('chapter_id', $this->id)
            ->whereNotNull('waitlist_position')
            ->max('waitlist_position');

        return ($max ?? 0) + 1;
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chapter_members')
            ->withPivot(['status', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * Membri ATTIVI del Pianeta (da chapter_members con status=active).
     * Usato per il conteggio corretto nella tabella admin.
     */
    public function activeMembers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chapter_members')
            ->withPivot(['status', 'joined_at'])
            ->withTimestamps()
            ->wherePivot('status', 'active');
    }

    /**
     * Tutti i profili membro iscritti a questo Pianeta (via chapter_members).
     * Diverso da memberProfiles() che usa active_chapter_id.
     * Usato dal MemberProfilesRelationManager per mostrare tutti i membri iscritti.
     *
     * Chapter → chapter_members (chapter_id) → member_profiles (user_id)
     */
    public function allMemberProfiles(): HasManyThrough
    {
        return $this->hasManyThrough(
            MemberProfile::class,   // modello finale
            ChapterMember::class,   // modello intermedio (pivot)
            'chapter_id',           // FK su chapter_members → chapters
            'user_id',              // FK su member_profiles → users
            'id',                   // PK su chapters
            'user_id'               // FK locale su chapter_members → users
        );
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * Profili dei membri il cui pianeta primario (attivo) è questo Pianeta.
     * FK esplicita perché la colonna è stata rinominata da chapter_id ad active_chapter_id.
     */
    public function memberProfiles(): HasMany
    {
        return $this->hasMany(MemberProfile::class, 'active_chapter_id');
    }

    /** Regioni geograficamente coperte da questo Pianeta (molti-a-molti). */
    public function coveredRegions(): BelongsToMany
    {
        return $this->belongsToMany(Region::class, 'chapter_region_coverage')
            ->withTimestamps();
    }

    /** Richieste di iscrizione ricevute. */
    public function joinRequests(): HasMany
    {
        return $this->hasMany(ChapterJoinRequest::class);
    }

    /** Inviti diretti emessi per questo Pianeta. */
    public function invitations(): HasMany
    {
        return $this->hasMany(ChapterInvitation::class);
    }

    /**
     * Leader multipli del Pianeta (molti-a-molti via chapter_leaders).
     * Sostituisce progressivamente il singolo leader_id.
     */
    public function leaders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chapter_leaders')
            ->withTimestamps();
    }

    /**
     * Ruoli definiti per questo Pianeta (es. "Presidente", "Tesoriere").
     */
    public function roles(): HasMany
    {
        return $this->hasMany(ChapterRole::class)->orderBy('sort_order')->orderBy('name');
    }

    public function professionDistributionSummary(): string
    {
        $rows = $this->memberProfiles()
            ->select('professions.name', DB::raw('count(*) as total'))
            ->join('professions', 'professions.id', '=', 'member_profiles.profession_id')
            ->groupBy('professions.name')
            ->orderByDesc('total')
            ->orderBy('professions.name')
            ->get();

        if ($rows->isEmpty()) {
            return 'Nessun professionista assegnato.';
        }

        return $rows
            ->map(fn ($row) => $row->name.': '.$row->total.'/'.$this->max_members_per_profession)
            ->implode("\n");
    }
}

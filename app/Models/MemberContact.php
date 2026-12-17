<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Voce della rubrica personale "I miei contatti".
 * contact_user_id = un membro di Kommunity; vuoto = contatto esterno (nome, azienda, email, telefono).
 * Le note e le etichette sono private: le vede solo il proprietario.
 */
class MemberContact extends Model
{
    public const SUGGESTED_TAGS = ['potential_client', 'partner', 'supplier', 'referrer', 'to_call'];

    protected $fillable = [
        'owner_id',
        'contact_user_id',
        'name',
        'company',
        'email',
        'phone',
        'met_at',
        'notes',
        'tags',
        'remind_at',
        'remind_note',
        'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'remind_at' => 'date',
            'reminded_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contactUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contact_user_id');
    }

    public function displayName(): string
    {
        return $this->contactUser?->name ?? (string) $this->name;
    }

    public function isExternal(): bool
    {
        return $this->contact_user_id === null;
    }
}

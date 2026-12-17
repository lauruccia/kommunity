<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OneToOneReference extends Model
{
    protected $fillable = [
        'one_to_one_request_id',
        'author_id',
        'recipient_id',
        'content',
        'rating',
        'tags',
        'is_recommended',
        'opportunity',
    ];

    protected function casts(): array
    {
        return [
            'tags'           => 'array',
            'is_recommended' => 'boolean',
            'opportunity'    => 'boolean',
            'rating'         => 'integer',
        ];
    }

    /** Tag competenze selezionabili */
    public static function availableTags(): array
    {
        return [
            'Preparato', 'Puntuale', 'Professionale',
            'Comunicativo', 'Competente', 'Disponibile',
            'Organizzato', 'Affidabile',
        ];
    }

    /**
     * Recensioni pubblicabili: solo di 1:1 completati (confermati da entrambi).
     * Il feedback si può lasciare già dopo la propria conferma, ma compare
     * sul profilo solo quando anche l'altra persona ha confermato l'incontro.
     */
    public function scopePublished(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereHas('oneToOneRequest', fn ($q) => $q->where('status', \App\Enums\OneToOneStatus::Completed->value));
    }

    public function oneToOneRequest(): BelongsTo
    {
        return $this->belongsTo(OneToOneRequest::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Storico del Pianeta: chi ha deciso cosa, e quando. */
class PlanetLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['chapter_id', 'actor_id', 'subject_id', 'subject_name', 'action', 'note'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }

    public static function record(int $chapterId, string $action, ?User $actor, ?User $subject = null, ?string $note = null, ?string $name = null): void
    {
        self::query()->create([
            'chapter_id' => $chapterId,
            'actor_id' => $actor?->id,
            'subject_id' => $subject?->id,
            'subject_name' => $subject ? null : $name,
            'action' => $action,
            'note' => filled($note) ? mb_substr($note, 0, 500) : null,
        ]);
    }

    public function sentence(): string
    {
        return __('planet_admin.log_' . $this->action, [
            'actor' => $this->actor?->name ?? __('planet_admin.log_someone'),
            'name' => $this->subject?->name ?? $this->subject_name ?? __('planet_admin.log_deleted_user'),
        ]);
    }
}

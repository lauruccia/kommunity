<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Persona non iscritta che partecipa a un evento. Il token è la sua chiave per la pagina personale. */
class EventGuest extends Model
{
    protected $fillable = ['event_id', 'inviter_id', 'name', 'email', 'profession', 'locale', 'token',
        'attended_at', 'reminder_sent_at', 'after_sent_at', 'membership_application_id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['attended_at' => 'datetime', 'reminder_sent_at' => 'datetime', 'after_sent_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(MembershipApplication::class, 'membership_application_id');
    }

    public function firstName(): string
    {
        return explode(' ', trim($this->name))[0];
    }
}

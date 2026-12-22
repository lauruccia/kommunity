<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * K-Match con approvazione admin: una coppia proposta dal calcolo che
 * aspetta l'ok del team prima di diventare un match visibile ai membri.
 */
class MemberMatchSuggestion extends Model
{
    public const PENDING  = 'pending';
    public const APPROVED = 'approved';
    /** Annullato all'approvazione perché una delle due persone non è più disponibile. */
    public const CANCELLED = 'cancelled';
    public const REJECTED = 'rejected';

    /** Coppie di prova del calcolo reciproco: le giudicano gli admin, ai membri non arriva nulla. */
    public const TRIAL = 'trial';
    public const TRIAL_GOOD = 'trial_good';
    public const TRIAL_BAD = 'trial_bad';
    public const TRIAL_OLD = 'trial_old';
    public const TRIALS = [self::TRIAL, self::TRIAL_GOOD, self::TRIAL_BAD, self::TRIAL_OLD];

    /** Motivi di scarto: servono a capire dove il calcolo sbaglia. */
    public const REJECT_REASONS = [
        'not_relevant' => 'Non c\'entrano tra loro',
        'competitors'  => 'Sono concorrenti',
        'already_know' => 'Si conoscono già',
        'wrong_data'   => 'Profilo incompleto o dati sbagliati',
        'not_now'      => 'Non è il momento giusto',
        'other'        => 'Altro',
    ];

    protected $fillable = [
        'user_a_id', 'user_b_id', 'pair_key', 'score', 'result', 'source', 'status',
        'reject_reason', 'admin_note', 'reviewed_by', 'reviewed_at', 'member_match_id',
    ];

    protected function casts(): array
    {
        return [
            'result'      => 'array',
            'score'       => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function userA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_a_id');
    }

    public function userB(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_b_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', self::PENDING);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Chi ha scelto "Non scrivermi più": resta solo un'impronta dell'indirizzo, non l'indirizzo. */
class GiftEmailBlock extends Model
{
    protected $fillable = ['email_hash'];
}

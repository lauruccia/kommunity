<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Copia del testo dello Statuto così com'era quando è stato accettato. */
class StatuteVersion extends Model
{
    protected $fillable = ['hash', 'title', 'content'];
}

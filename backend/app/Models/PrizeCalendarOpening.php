<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Casella aperta da un utente (una sola volta). */
class PrizeCalendarOpening extends Model
{
    protected $fillable = ['prize_calendar_id', 'user_id', 'position', 'coins'];

    protected $casts = ['position' => 'integer', 'coins' => 'integer'];
}

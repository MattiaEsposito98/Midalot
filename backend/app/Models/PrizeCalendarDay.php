<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Casella di un calendario a premi: monete, eventuale oggetto e gioco consigliato. */
class PrizeCalendarDay extends Model
{
    protected $fillable = ['prize_calendar_id', 'position', 'coins', 'avatar_item_id', 'game'];

    protected $casts = ['position' => 'integer', 'coins' => 'integer'];

    public function item()
    {
        return $this->belongsTo(AvatarItem::class, 'avatar_item_id');
    }
}

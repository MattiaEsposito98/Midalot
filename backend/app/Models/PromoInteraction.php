<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cosa ha fatto un utente collegato con un annuncio in Home: click e "Nascondi". */
class PromoInteraction extends Model
{
    public const DIMORA3D = 'dimora3d';

    protected $fillable = ['user_id', 'promo', 'clicks', 'last_clicked_at', 'closed_at'];

    protected function casts(): array
    {
        return [
            'clicks' => 'integer',
            'last_clicked_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

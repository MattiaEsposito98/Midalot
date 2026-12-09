<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Agenda e registro delle azioni dei profili gestiti da Midalot. */
class BotAction extends Model
{
    public const KIND_DAY = 'day';
    public const KIND_LOGIN = 'login';
    public const KIND_ONESHOT = 'oneshot';
    public const KIND_TRAINING = 'training';
    public const KIND_MINIGIOCO = 'minigioco';
    public const KIND_CHALLENGE = 'challenge';
    public const KIND_AVATAR = 'avatar';
    public const KIND_SHOP = 'shop';
    public const KIND_PORTRAIT = 'portrait';

    protected $fillable = ['user_id', 'kind', 'target_id', 'scheduled_at', 'status', 'done_at', 'score', 'note'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

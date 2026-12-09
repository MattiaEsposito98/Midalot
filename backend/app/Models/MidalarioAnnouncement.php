<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un invio dell'email di annuncio di un Midalario. Le email partono a lotti dal
 * comando app:send-midalario-announcements (ogni minuto), che avanza con last_user_id.
 */
class MidalarioAnnouncement extends Model
{
    public const BATCH_SIZE = 30;

    protected $fillable = [
        'quiz_id', 'sent_by', 'subject', 'body', 'status',
        'total', 'sent', 'failed', 'last_user_id', 'finished_at',
    ];

    protected $casts = [
        'finished_at' => 'datetime',
    ];

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** Chi riceve gli annunci: utenti veri (no admin, no profili gestiti da Midalot), con email verificata e avvisi attivi. */
    public static function recipients(): Builder
    {
        return User::query()
            ->humans()
            ->whereNotNull('email_verified_at')
            ->where('midalario_emails', true);
    }
}

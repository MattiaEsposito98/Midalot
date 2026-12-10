<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class MidalarioFocusEvent extends Model
{
    public const UPDATED_AT = null;

    // created_at ha i millisecondi (timestamp(3)): servono per confrontare le uscite con i tempi di risposta.
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** Oltre questo numero di eventi per giocatore e partita non si registra piu' nulla. */
    public const MAX_PER_USER = 300;

    protected $fillable = [
        'quiz_id',
        'user_id',
        'event',
        'kind',
        'question_index',
        'away_ms',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'question_index' => 'integer',
        'away_ms' => 'integer',
    ];

    /**
     * Uscite di un giocatore, ognuna con la domanda in cui e' uscito e quanto
     * e' rimasto fuori (dal "return" successivo; null se non e' tornato).
     *
     * @param  Collection<int, self>  $events  eventi di un solo giocatore
     * @return Collection<int, array{at: mixed, kind: string, question_index: ?int, away_ms: ?int}>
     */
    public static function pairLeaves(Collection $events): Collection
    {
        $leaves = collect();
        $open = null;

        foreach ($events->sortBy('id') as $event) {
            if ($event->event === 'leave') {
                if ($open !== null) {
                    $leaves->push($open);
                }
                $open = ['at' => $event->created_at, 'kind' => $event->kind, 'question_index' => $event->question_index, 'away_ms' => null];
            } elseif ($event->event === 'return' && $open !== null) {
                $open['away_ms'] = $event->away_ms;
                // Il tipo definitivo arriva al ritorno: si esce con "blur" e,
                // se poi la pagina si nasconde (cambio app), diventa "hidden".
                $open['kind'] = $event->kind;
                $leaves->push($open);
                $open = null;
            }
        }

        if ($open !== null) {
            $leaves->push($open);
        }

        return $leaves;
    }
}

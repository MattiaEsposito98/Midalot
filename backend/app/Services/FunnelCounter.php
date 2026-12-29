<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Contatori anonimi del percorso dei visitatori, per giorno ed evento.
 * Non salvano nulla che identifichi una persona: servono solo a sapere
 * quanti passano da un passaggio all'altro, anche senza consenso ai cookie.
 */
class FunnelCounter
{
    /** Eventi in ordine di percorso, con l'etichetta mostrata in admin. */
    public const EVENTS = [
        'visita' => 'Visite al sito',
        'ruota_vista' => 'Aperture della ruota dei nomi',
        'ruota_usata' => 'Visite in cui la ruota e\' stata girata',
        'training_ospite_inizio' => 'Training iniziati da ospite',
        'training_ospite_fine' => 'Training finiti da ospite',
        'registrazione_aperta' => 'Aperture della pagina di registrazione',
        'iscrizione' => 'Iscrizioni inviate',
        // Annuncio Dimora3D in Home (PromoController): l'origine qui vale "ospite" o "utente".
        'dimora3d_vista' => 'Annuncio Dimora3D visto',
        'dimora3d_click' => 'Annuncio Dimora3D cliccato',
        'dimora3d_chiusa' => 'Annuncio Dimora3D nascosto',
    ];

    /** Eventi che puo' segnalare il browser (gli altri li conta solo il server). */
    public const CLIENT_EVENTS = ['visita', 'ruota_vista', 'ruota_usata', 'registrazione_aperta'];

    public static function hit(string $event, ?string $source = null): void
    {
        if (! array_key_exists($event, self::EVENTS)) {
            return;
        }

        try {
            $now = now();
            DB::table('funnel_counts')->upsert(
                [[
                    'day' => $now->toDateString(),
                    'event' => $event,
                    'source' => self::cleanSource($source),
                    'hits' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['day', 'event', 'source'],
                ['hits' => DB::raw('hits + 1'), 'updated_at' => $now]
            );
        } catch (\Throwable $e) {
            // Un contatore non deve mai far fallire una pagina o una registrazione.
            report($e);
        }
    }

    /** Stessa pulizia delle etichette di origine: minuscole, lettere, numeri e _ . -, massimo 40. */
    public static function cleanSource(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return substr(preg_replace('/[^a-z0-9_.-]/', '', strtolower($value)), 0, 40);
    }
}

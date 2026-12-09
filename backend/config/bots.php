<?php

/*
|--------------------------------------------------------------------------
| Profili di gioco gestiti da Midalot ("bot")
|--------------------------------------------------------------------------
| Piano completo: docs/13-piano-bot-classifica.md (privato). Giocano dalle
| stesse API degli utenti; premi, badge ed email li escludono (users.is_bot).
|
| Taratura sui dati reali del 2026-12-09: 25-41 giocatori al mese, picchi di
| gioco 8-10 e 19-22, 1-3 One Shot e 3-5 minigiochi a settimana.
*/

return [
    // Interruttore generale: finche' e' false il tick non fa nulla.
    'enabled' => (bool) env('BOTS_ENABLED', false),

    // Azioni eseguite al massimo per bot a ogni tick (ogni 10 minuti).
    'max_actions_per_tick' => 2,

    // Un gioco nuovo (One Shot o minigioco) si gioca tra 2 e 48 ore dopo che compare (mai subito).
    'game_delay_hours' => [2, 48],

    // Sfide ricevute: si giocano tra 2 e 30 ore dopo; ogni tanto il bot rifiuta.
    'challenge_delay_hours' => [2, 30],
    'challenge_decline_prob' => 0.10,

    // Se il bot e' gia' sopra la sua fascia, riprova piu' tardi (ore).
    'postpone_hours' => [12, 24],

    // Utente "attivo" nel mese: almeno questi punti (centesimi, 3000 = 30,00).
    'active_min_score' => 3000,

    // Pausa (ms) tra una domanda e l'altra: One Shot 250 ms + lettura, Training 1500 ms di feedback.
    'gap_ms' => ['oneshot' => [400, 1500], 'training' => [1700, 3000]],

    // Peso di ogni ora del giorno (partite reali da ottobre a dicembre 2026).
    'hour_weights' => [
        7 => 23, 8 => 71, 9 => 70, 10 => 50, 11 => 45, 12 => 48, 13 => 31, 14 => 20, 15 => 27,
        16 => 25, 17 => 40, 18 => 53, 19 => 60, 20 => 59, 21 => 153, 22 => 57, 23 => 37,
    ],

    /*
    | p_correct: probabilita' di risposta giusta (p_minigioco per i round dei minigiochi).
    | answer_time: frazione del tempo della domanda usata per rispondere giusto.
    | timeout_share: quota degli errori che sono "tempo scaduto" invece di risposta sbagliata.
    | login_prob / off_day_prob / training_prob: probabilita' giornaliere.
    | shop_per_week: visite al negozio a settimana (compra solo se ha monete).
    | game_quota: probabilita' di giocare un gioco nuovo.
    | cap_rank: il bot gioca solo se ha meno punti dell'utente vero in quella
    |   posizione del mese (cap_rank_quiet quando gli utenti attivi sono meno di 5).
    */
    'profiles' => [
        'scarso' => [
            'p_correct' => 0.55, 'p_minigioco' => 0.50, 'answer_time' => [0.40, 0.75], 'timeout_share' => 0.20,
            'login_prob' => 0.50, 'off_day_prob' => 0.30, 'game_quota' => 0.50,
            'training_prob' => 0.15, 'training_sessions' => [1, 1], 'shop_per_week' => 0.25,
            'cap_rank' => 12, 'cap_rank_quiet' => 12,
        ],
        'medio' => [
            'p_correct' => 0.70, 'p_minigioco' => 0.68, 'answer_time' => [0.30, 0.60], 'timeout_share' => 0.15,
            'login_prob' => 0.70, 'off_day_prob' => 0.20, 'game_quota' => 0.70,
            'training_prob' => 0.25, 'training_sessions' => [1, 2], 'shop_per_week' => 0.5,
            'cap_rank' => 7, 'cap_rank_quiet' => 7,
        ],
        'forte' => [
            'p_correct' => 0.85, 'p_minigioco' => 0.85, 'answer_time' => [0.20, 0.50], 'timeout_share' => 0.10,
            'login_prob' => 0.90, 'off_day_prob' => 0.10, 'game_quota' => 0.90,
            'training_prob' => 0.35, 'training_sessions' => [1, 2], 'shop_per_week' => 0.8,
            'cap_rank' => 5, 'cap_rank_quiet' => 3,
        ],
    ],
];

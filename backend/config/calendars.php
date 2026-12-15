<?php

/*
|--------------------------------------------------------------------------
| Calendari a premi
|--------------------------------------------------------------------------
| Scelte disponibili nel pannello admin "Calendari a premi". Date, monete e
| premi di ogni calendario stanno nel database, non qui.
|
| - games: gioco consigliato in una casella (path = pagina del sito).
| - palettes: colori della pagina; i valori CSS sono in
|   frontend/src/pages/Calendario/Calendario.module.css (stesse chiavi).
*/

return [
    'max_days' => 31,

    // Monete in piu' se chi apre la casella possiede gia' l'oggetto che contiene.
    'duplicate_coins' => 100,

    'games' => [
        'one_shot' => ['label' => 'Quiz One Shot', 'icon' => 'bi-grid-1x2-fill', 'path' => '/quiz-one-shot'],
        'training' => ['label' => 'Training', 'icon' => 'bi-lightning-charge-fill', 'path' => '/training'],
        'sfida' => ['label' => 'Sfida un amico', 'icon' => 'bi-lightning-charge', 'path' => '/sfide'],
        'midalario' => ['label' => 'Il Midalario', 'icon' => 'bi-broadcast', 'path' => '/midalario'],
        'tastiera_rotta' => ['label' => 'Tastiera Rotta', 'icon' => 'bi-keyboard', 'path' => '/minigiochi'],
        'salto_temporale' => ['label' => 'Salto Temporale', 'icon' => 'bi-hourglass-split', 'path' => '/minigiochi'],
        'trova_intruso' => ['label' => "Trova l'Intruso", 'icon' => 'bi-search', 'path' => '/minigiochi'],
        'vero_falso' => ['label' => 'Vero o Falso', 'icon' => 'bi-check2-circle', 'path' => '/minigiochi'],
    ],

    'palettes' => [
        'inverno' => 'Inverno (Natale, Befana)',
        'estate' => 'Estate',
        'primavera' => 'Primavera (Pasqua)',
        'halloween' => 'Halloween',
        'carnevale' => 'Carnevale',
        'midalot' => 'Colori Midalot',
    ],
];

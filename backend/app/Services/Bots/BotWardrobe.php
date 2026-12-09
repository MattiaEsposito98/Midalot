<?php

namespace App\Services\Bots;

use App\Models\User;
use Carbon\Carbon;

/**
 * Avatar dei profili gestiti da Midalot: aspetto iniziale e acquisti nel
 * negozio con le monete guadagnate giocando, sempre dalle API vere (stesse
 * regole di livello, prezzo e sconti degli utenti). Il ritratto (PNG) lo puo'
 * fare solo un browser: vedi app:bots-portrait e scripts/bot-portrait.mjs.
 */
class BotWardrobe
{
    /** Zone che i giocatori comprano di piu' (dati reali 2026-12-09), con un peso. */
    private const SLOT_WEIGHTS = [
        'legs' => 4, 'torso' => 4, 'frame' => 4, 'feet' => 3, 'handL' => 3,
        'background' => 3, 'head' => 3, 'handR' => 2, 'neck' => 1, 'face' => 1,
    ];

    private const SKIN = ['#f6c9a4', '#f1c27d', '#e0ac69', '#c68642', '#8d5524', '#ffdbac'];
    private const HAIR_COLOR = ['#5a3825', '#2b1d14', '#0f0f0f', '#a0522d', '#d6b370', '#8b4513', '#3b2a1a'];
    private const EYES = ['#2b1d14', '#3d6b35', '#2f5fd0', '#5a3825', '#6b8e9b'];
    private const EMBLEM = ['#2f5fd0', '#d63031', '#00a86b', '#8e44ad', '#f39c12', '#16a085', '#ffd54a', '#ffffff'];

    public function __construct(private BotDice $dice)
    {
    }

    /** Aspetto casuale ma credibile (capelli e barba coerenti col genere). */
    public function randomLook(?string $gender = null): array
    {
        $gender ??= $this->dice->pick(['m', 'f']);
        $hair = $gender === 'f'
            ? ['lungo', 'coda', 'codini', 'chignon', 'treccia', 'caschetto', 'ricci', 'riga']
            : ['corto', 'riga', 'spettinato', 'ricci', 'cresta', 'afro', 'rasato', 'corto'];
        $bg = $this->dice->pick(self::EMBLEM);
        $fg = $this->dice->pick(array_values(array_diff(self::EMBLEM, [$bg])));

        return [
            'gender' => $gender,
            'skin' => $this->dice->pick(self::SKIN),
            'faceShape' => $this->dice->pick(config('avatar.appearance.faceShape')),
            'brows' => $this->dice->pick(config('avatar.appearance.brows')),
            'mouth' => $this->dice->pick(config('avatar.appearance.mouth')),
            'beard' => $gender === 'f' || $this->dice->chance(0.6) ? 'nessuna' : $this->dice->pick(['baffi', 'pizzetto', 'corta', 'folta']),
            'freckles' => $this->dice->chance(0.15),
            'hair' => $this->dice->pick($hair),
            'hairColor' => $this->dice->pick(self::HAIR_COLOR),
            'eyes' => $this->dice->pick(self::EYES),
            'emblem' => ['bg' => $bg, 'fg' => $fg, 'symbol' => $this->dice->pick(config('avatar.emblem_symbols'))],
        ];
    }

    /** Salva l'aspetto (dalla stessa API della pagina /avatar). */
    public function saveLook(User $bot, array $look, Carbon $at): void
    {
        (new BotApi($bot))->session(function (BotApi $api) use ($look, $at) {
            $api->at($at);
            $current = $api->get('/avatar')['config'];
            $api->put('/avatar', [...$look, 'equipped' => $current['equipped'] ?? [], 'itemColors' => $current['itemColors'] ?? []]);
        });
    }

    /**
     * Zone preferite del bot (sempre le stesse per lo stesso bot): cosi' ha uno
     * stile riconoscibile e non cambia tutto ogni settimana.
     *
     * @return list<string>
     */
    public function preferredSlots(User $bot): array
    {
        $slots = array_keys(self::SLOT_WEIGHTS);
        usort($slots, fn ($a, $b) => crc32($bot->id.$a) <=> crc32($bot->id.$b));

        return array_slice($slots, 0, 4);
    }

    /**
     * Va nel negozio: compra un oggetto di una zona preferita che puo'
     * permettersi tenendo da parte un po' di monete (meglio se in vetrina) e
     * lo indossa. Se non c'e' niente da comprare, a volte indossa un oggetto
     * gia' suo (regali di livello) in una zona preferita.
     *
     * @return string|null cosa ha fatto (null = niente)
     */
    public function shop(User $bot, Carbon $at): ?string
    {
        $slots = $this->preferredSlots($bot);

        return (new BotApi($bot))->session(function (BotApi $api) use ($at, $slots) {
            $api->at($at);
            $data = $api->get('/avatar');
            $owned = array_flip($data['owned'] ?? []);
            $budget = (int) floor(($data['coins'] ?? 0) * 0.7);
            $level = (int) ($data['level'] ?? 1);

            $choices = collect($data['catalog'] ?? [])
                ->filter(fn ($i) => in_array($i['slot'], $slots, true)
                    && ! isset($owned[$i['key']])
                    && $i['price'] !== null && $i['price'] > 0 && $i['price'] <= $budget
                    && ($i['shop_min_level'] ?? 1) <= $level)
                ->values();

            $config = $data['config'];
            $done = null;

            if ($choices->isNotEmpty()) {
                // In vetrina conta tre volte: si compra volentieri quello scontato.
                $weights = $choices->mapWithKeys(fn ($i, $k) => [$k => ! empty($i['showcase']) ? 3 : 1])->all();
                $item = $choices[$this->dice->weighted($weights)];

                $api->at($at->copy()->addSeconds($this->dice->int(20, 90)));
                $bought = $api->post('/avatar/shop/'.$item['key']);
                $config['equipped'][$item['slot']] = $item['key'];
                $paid = (int) ($data['coins'] ?? 0) - (int) ($bought['coins'] ?? 0);
                $done = "comprato {$item['key']} ({$paid} monete)";
            } else {
                $mine = collect($data['catalog'] ?? [])
                    ->filter(fn ($i) => in_array($i['slot'], $slots, true) && isset($owned[$i['key']])
                        && ($config['equipped'][$i['slot']] ?? null) !== $i['key'])
                    ->values();

                if ($mine->isEmpty() || ! $this->dice->chance(0.5)) {
                    return null;
                }

                $item = $this->dice->pick($mine->all());
                $config['equipped'][$item['slot']] = $item['key'];
                $done = "indossa {$item['key']}";
            }

            $api->at($at->copy()->addSeconds($this->dice->int(100, 200)));
            $api->put('/avatar', $config);

            return $done;
        });
    }
}

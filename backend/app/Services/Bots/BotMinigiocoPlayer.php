<?php

namespace App\Services\Bots;

use App\Models\Minigioco;
use App\Models\MinigiocoRound;
use App\Models\User;
use App\Services\SaltoTemporaleItemOrder;
use Carbon\Carbon;

/**
 * I bot giocano i minigiochi dalle API vere. Per ogni tipo c'e' un
 * "risolutore" che conosce la risposta giusta dal database e la usa con la
 * probabilita' del profilo (p_minigioco), altrimenti sbaglia o lascia
 * scadere il tempo. Un tipo nuovo di minigioco richiede il suo risolutore
 * (vedi docs/04-minigiochi.md sezione 10): finche' manca, il bot lo salta.
 */
class BotMinigiocoPlayer
{
    public const TIPI = ['tastiera_rotta', 'salto_temporale', 'trova_intruso', 'vero_falso'];

    public function __construct(private BotDice $dice)
    {
    }

    /** @return array{score:int, correct:int, rounds:int} */
    public function play(User $bot, Minigioco $minigioco, Carbon $finishAt): array
    {
        $profile = BotPlayer::profile($bot);
        $p = (float) ($profile['p_minigioco'] ?? $profile['p_correct']);
        $rounds = $minigioco->rounds()->count();
        $avgLimitMs = (int) round(($minigioco->rounds()->avg('time_limit_seconds') ?: 20) * 1000);
        $start = $finishAt->copy()->subMilliseconds($rounds * ($avgLimitMs * 0.55 + 1500) + 4000);

        return (new BotApi($bot))->session(function (BotApi $api) use ($bot, $minigioco, $start, $profile, $p) {
            $clock = $start->copy();
            $api->at($clock);
            $res = $api->post("/minigiochi/{$minigioco->id}/start");
            $attemptId = $res['attempt_id'];
            $correct = 0;

            foreach ($res['rounds'] as $payload) {
                $round = MinigiocoRound::with('items')->findOrFail($payload['id']);
                $limitMs = (int) $round->time_limit_seconds * 1000;
                $ok = $this->dice->chance($p);
                $elapsed = 0;
                $after = [];

                foreach ($this->moves($bot, $minigioco->tipo, $round, $payload, $ok, $profile, $limitMs) as [$risposta, $timeMs]) {
                    $clock->addMilliseconds($timeMs - $elapsed);
                    $elapsed = $timeMs;
                    $api->at($clock);
                    $out = $api->post('/minigiochi/answer', [
                        'attempt_id' => $attemptId,
                        'round_id' => $round->id,
                        'risposta' => $risposta,
                        'time_taken' => $timeMs,
                    ]);

                    if (! empty($out['correct'])) {
                        $correct++;
                    }
                    $after = $out;
                }

                // Pausa prima del round dopo (piu' lunga se c'e' una spiegazione da leggere).
                $spiegazione = (string) ($after['spiegazione'] ?? $after['intruso_spiegazione'] ?? '');
                $clock->addMilliseconds($spiegazione !== ''
                    ? min(7000, max(2200, 900 + mb_strlen($spiegazione) * 35))
                    : $this->dice->int(500, 1200));
            }

            $api->at($clock);
            $out = $api->post('/minigiochi/finish', ['attempt_id' => $attemptId]);

            return ['score' => (int) ($out['score'] ?? 0), 'correct' => $correct, 'rounds' => count($res['rounds'])];
        });
    }

    /**
     * Invii per un round: lista di [risposta, tempo dall'inizio del round in ms].
     *
     * @return list<array{0:mixed, 1:int}>
     */
    private function moves(User $bot, string $tipo, MinigiocoRound $round, array $payload, bool $ok, array $profile, int $limitMs): array
    {
        [$min, $max] = $profile['answer_time'];
        // Scrivere una parola richiede piu' tempo che toccare un pulsante.
        $slower = $tipo === 'tastiera_rotta' || $tipo === 'salto_temporale' ? 0.12 : 0.0;
        $time = fn (float $extra = 0) => max(1500, min($limitMs - 200, (int) round($limitMs * min(0.95, $this->dice->between($min + $slower + $extra, $max + $slower + $extra)))));

        $timeout = ! $ok && $this->dice->chance($profile['timeout_share']);
        if ($timeout) {
            return [[null, $limitMs]];
        }

        switch ($tipo) {
            case 'vero_falso':
                $giusta = (bool) $round->risposta_corretta;

                return [[$ok ? $giusta : ! $giusta, $time()]];

            case 'trova_intruso':
                $items = $round->items;
                $intruso = $items->firstWhere('is_intruso', true);
                $altri = $items->where('is_intruso', false)->pluck('id')->all();
                $scelta = $ok || ! $altri ? $intruso?->id : $this->dice->pick($altri);

                return [[(int) $scelta, $time()]];

            case 'salto_temporale':
                $map = SaltoTemporaleItemOrder::realToDisplay($round, (int) $bot->id);
                $giusto = $round->items->pluck('id')->map(fn ($id) => $map[(int) $id])->all();
                $ordine = $ok ? $giusto : $this->wrongOrder($giusto);

                return [[$ordine, $time()]];

            default: // tastiera_rotta: si puo' riprovare finche' il tempo non scade
                $parola = (string) $round->parola_originale;
                $cifrata = (string) ($payload['parola_cifrata'] ?? $parola.'X');
                $sbagliata = $cifrata !== $parola ? $cifrata : $parola.'A';

                if ($ok) {
                    // A volte un tentativo sbagliato prima di quello giusto.
                    if ($this->dice->chance(0.25)) {
                        $t1 = $time(-0.1);
                        $t2 = min($limitMs - 200, $t1 + $this->dice->int(1500, 4000));

                        return $t2 > $t1 ? [[$sbagliata, $t1], [$parola, $t2]] : [[$parola, $t1]];
                    }

                    return [[$parola, $time()]];
                }

                $t1 = $time();

                return [[$sbagliata, $t1], [null, $limitMs]];
        }
    }

    /** Un ordine sbagliato: scambia due elementi vicini. */
    private function wrongOrder(array $order): array
    {
        if (count($order) < 2) {
            return $order;
        }

        $i = $this->dice->int(0, count($order) - 2);
        [$order[$i], $order[$i + 1]] = [$order[$i + 1], $order[$i]];

        return $order;
    }
}

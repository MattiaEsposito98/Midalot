<?php

namespace App\Services\Bots;

use Random\Engine\Mt19937;
use Random\Randomizer;

/** Casualita' dei bot; con un seme fisso i test sono ripetibili. */
class BotDice
{
    private Randomizer $rng;

    public function __construct(?int $seed = null)
    {
        $this->rng = new Randomizer($seed === null ? null : new Mt19937($seed));
    }

    /** Numero tra 0 e 1. */
    public function float(): float
    {
        return $this->rng->getInt(0, 1_000_000) / 1_000_000;
    }

    public function chance(float $probability): bool
    {
        return $probability > 0 && $this->float() < $probability;
    }

    public function between(float $min, float $max): float
    {
        return $min + ($max - $min) * $this->float();
    }

    public function int(int $min, int $max): int
    {
        return $this->rng->getInt($min, $max);
    }

    public function pick(array $items): mixed
    {
        return $items[array_keys($items)[$this->rng->getInt(0, count($items) - 1)]];
    }

    /** Chiave scelta in proporzione al peso (es. ora del giorno => partite). */
    public function weighted(array $weights): int|string
    {
        $total = array_sum($weights);
        $roll = $this->float() * $total;

        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }
}

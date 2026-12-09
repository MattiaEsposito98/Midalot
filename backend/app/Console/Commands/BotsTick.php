<?php

namespace App\Console\Commands;

use App\Services\Bots\BotEngine;
use Illuminate\Console\Command;

/** Un giro del motore dei bot (schedulato ogni 10 minuti, bootstrap/app.php). */
class BotsTick extends Command
{
    protected $signature = 'app:bots-tick {--force : Gira anche se BOTS_ENABLED e\' false}';

    protected $description = 'Fa giocare i profili gestiti da Midalot secondo la loro agenda.';

    public function handle(BotEngine $engine): int
    {
        if (! config('bots.enabled') && ! $this->option('force')) {
            return self::SUCCESS;
        }

        foreach ($engine->tick() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}

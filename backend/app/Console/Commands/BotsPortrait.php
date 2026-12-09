<?php

namespace App\Console\Commands;

use App\Models\BotAction;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Il ritratto dell'avatar (PNG) lo disegna il browser con la grafica 3D:
 * il server non puo' farlo da solo. Questo comando elenca i bot che ne hanno
 * bisogno e, con --token, crea un token temporaneo (30 minuti) da passare a
 * scripts/bot-portrait.mjs, che apre /avatar?ritratto=1 con Edge senza finestra.
 */
class BotsPortrait extends Command
{
    protected $signature = 'app:bots-portrait {nickname? : Bot di cui fare il ritratto} {--token : Stampa un token temporaneo per lo script}';

    protected $description = 'Elenca i bot che hanno bisogno di un ritratto nuovo o crea il token temporaneo per farlo.';

    public function handle(): int
    {
        if (! $this->argument('nickname')) {
            $rows = User::where('is_bot', true)->get()->map(fn (User $bot) => [
                $bot->nickname,
                $bot->avatar_url ? 'si' : 'no',
                BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_PORTRAIT)->where('status', 'waiting')->exists() ? 'DA FARE' : '-',
            ]);
            $this->table(['Bot', 'Ritratto', 'Da aggiornare'], $rows->all());

            return self::SUCCESS;
        }

        $bot = User::where('is_bot', true)->where('nickname', strtolower($this->argument('nickname')))->first();
        if (! $bot) {
            $this->error('Bot non trovato.');

            return self::FAILURE;
        }

        if (! $this->option('token')) {
            $this->info('Aggiungi --token per creare il token temporaneo.');

            return self::SUCCESS;
        }

        $bot->tokens()->where('name', 'bot-portrait')->delete();
        // Solo il token sulla riga, cosi' lo script puo' leggerlo dall'output.
        $this->line($bot->createToken('bot-portrait', ['*'], now()->addMinutes(30))->plainTextToken);

        return self::SUCCESS;
    }
}

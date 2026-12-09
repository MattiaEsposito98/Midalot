<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Crea un profilo di gioco gestito da Midalot (docs/13-piano-bot-classifica.md).
 * Email su un dominio che non riceve posta (e comunque bloccata da SkipMailToBots),
 * password casuale mai mostrata: il bot entra solo con token temporanei del motore.
 */
class BotsCreate extends Command
{
    protected $signature = 'app:bots-create
        {nickname : Nickname pubblico}
        {profile : scarso | medio | forte}
        {--name= : Nome (default: il nickname)}
        {--city= : Nome della citta\' (default: nessuna)}
        {--birth=2000-01-01 : Data di nascita}';

    protected $description = 'Crea un profilo di gioco gestito da Midalot (escluso da premi, badge ed email).';

    public function handle(): int
    {
        $nickname = strtolower(trim($this->argument('nickname')));
        $profile = $this->argument('profile');

        if (! array_key_exists($profile, (array) config('bots.profiles'))) {
            $this->error('Profilo non valido: usa '.implode(', ', array_keys(config('bots.profiles'))).'.');

            return self::FAILURE;
        }

        if (User::where('nickname', $nickname)->exists()) {
            $this->error("Il nickname {$nickname} e' gia' usato.");

            return self::FAILURE;
        }

        $cityId = null;
        if ($this->option('city')) {
            $cityId = City::where('name', $this->option('city'))->value('id');
            if (! $cityId) {
                $this->error('Citta\' non trovata.');

                return self::FAILURE;
            }
        }

        $user = new User([
            'name' => $this->option('name') ?: $nickname,
            'nickname' => $nickname,
            'email' => $nickname.'@bot.midalot.invalid',
            'password' => Hash::make(Str::random(48)),
            'birth_date' => $this->option('birth'),
            'city_id' => $cityId,
            'privacy_accepted_at' => now(),
            'terms_accepted_at' => now(),
            'rules_accepted_at' => now(),
        ]);
        $user->forceFill([
            'is_bot' => true,
            'bot_profile' => $profile,
            'email_verified_at' => now(),
        ])->save();

        $this->info("Creato {$nickname} (id {$user->id}, profilo {$profile}).");

        return self::SUCCESS;
    }
}

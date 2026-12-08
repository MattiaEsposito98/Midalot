<?php

namespace App\Console\Commands;

use App\Models\ShopEvent;
use App\Models\User;
use App\Services\AvatarService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Regalo di monete all'inizio di un evento del negozio (es. 100 monete quando
 * parte la Settimana dei supereroi), cosi' tutti possono comprare qualcosa.
 * Gira ogni minuto: appena un evento e' iniziato accredita le monete a tutti
 * gli utenti (non admin, email verificata) una sola volta e lascia l'avviso
 * nel popup delle novita' (tabella prize_awards, kind "event").
 */
class SendShopEventGifts extends Command
{
    protected $signature = 'app:send-shop-event-gifts';

    protected $description = 'Accredita le monete regalo degli eventi del negozio appena iniziati';

    public function handle(AvatarService $avatar): int
    {
        $events = ShopEvent::where('is_active', true)
            ->where('gift_coins', '>', 0)
            ->whereNull('gift_sent_at')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->get();

        foreach ($events as $event) {
            $given = 0;

            User::where('is_admin', false)
                ->whereNotNull('email_verified_at')
                ->select('id')
                ->chunkById(200, function ($users) use ($event, $avatar, &$given) {
                    foreach ($users as $user) {
                        $done = DB::transaction(function () use ($event, $avatar, $user) {
                            // Una sola volta per (utente, evento): rilanciare non raddoppia.
                            if (! $avatar->addCoins($user->id, 'event_gift', $event->id, $event->gift_coins)) {
                                return false;
                            }

                            DB::table('prize_awards')->insertOrIgnore([
                                'user_id' => $user->id,
                                'kind' => 'event',
                                'ref' => (string) $event->id,
                                'label' => mb_substr('Regalo: '.$event->name, 0, 150),
                                'position' => 0,
                                'coins' => $event->gift_coins,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);

                            return true;
                        });

                        $given += $done ? 1 : 0;
                    }
                });

            $event->forceFill(['gift_sent_at' => now()])->save();
            $this->info("{$event->name}: {$event->gift_coins} monete a {$given} utenti.");
        }

        return self::SUCCESS;
    }
}

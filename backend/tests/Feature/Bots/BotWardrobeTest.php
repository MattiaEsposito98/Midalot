<?php

namespace Tests\Feature\Bots;

use App\Models\AvatarItem;
use App\Models\BotAction;
use App\Models\User;
use App\Models\UserAvatar;
use App\Models\UserAvatarItem;
use App\Services\Bots\BotDice;
use App\Services\Bots\BotEngine;
use App\Services\Bots\BotWardrobe;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Avatar, negozio e ritratto dei profili gestiti da Midalot. */
class BotWardrobeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(BotDice::class, new BotDice(3));
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));

        foreach (['torso' => 'maglietta_bianca', 'legs' => 'jeans', 'feet' => 'sneakers'] as $slot => $key) {
            $this->item($key, ['slot' => $slot, 'unlock_level' => 1, 'price' => null]);
        }
        config(['bots.profiles.medio' => array_merge(config('bots.profiles.medio'), [
            'off_day_prob' => 0.0, 'login_prob' => 0.0, 'training_prob' => 0.0, 'shop_per_week' => 0.0,
        ])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(string $key, array $extra = []): AvatarItem
    {
        return AvatarItem::create(array_merge([
            'key' => $key, 'name' => ucfirst($key), 'slot' => 'back', 'rarity' => 'comune',
            'unlock_level' => null, 'price' => 300, 'shop_min_level' => 1,
            'is_exclusive' => false, 'exclusive_open' => false, 'is_active' => true, 'sort_order' => 1,
        ], $extra));
    }

    private function bot(): User
    {
        $this->artisan('app:bots-create', ['nickname' => 'bot_look', 'profile' => 'medio'])->assertExitCode(0);

        return User::where('nickname', 'bot_look')->firstOrFail();
    }

    public function test_il_primo_giorno_il_bot_si_fa_l_avatar_e_chiede_il_ritratto(): void
    {
        $bot = $this->bot();

        app(BotEngine::class)->tick(now());
        $azione = BotAction::where('user_id', $bot->id)->where('kind', 'avatar')->firstOrFail();
        app(BotEngine::class)->tick($azione->scheduled_at->copy()->addMinutes(3));

        $config = UserAvatar::where('user_id', $bot->id)->firstOrFail()->config;
        $this->assertContains($config['gender'], ['m', 'f']);
        if ($config['gender'] === 'f') {
            $this->assertSame('nessuna', $config['beard']);
        }
        $this->assertSame('maglietta_bianca', $config['equipped']['torso']);
        $this->assertSame('waiting', BotAction::where('user_id', $bot->id)->where('kind', 'portrait')->value('status'));

        // Il giorno dopo non rifa' l'avatar.
        app(BotEngine::class)->tick(now()->addDay());
        $this->assertSame(1, BotAction::where('user_id', $bot->id)->where('kind', 'avatar')->count());
    }

    public function test_il_bot_compra_con_le_sue_monete_in_una_zona_preferita_e_lo_indossa(): void
    {
        $bot = $this->bot();
        $bot->forceFill(['coins' => 1000])->save();
        $wardrobe = app(BotWardrobe::class);
        $wardrobe->saveLook($bot, $wardrobe->randomLook('m'), now());

        $preferite = $wardrobe->preferredSlots($bot);
        $this->item('oggetto_preferito', ['slot' => $preferite[0], 'price' => 400]);
        $this->item('troppo_caro', ['slot' => $preferite[1], 'price' => 900]);
        $this->item('zona_ignorata', ['slot' => 'pet', 'price' => 100]);

        $fatto = $wardrobe->shop($bot, now());

        $spesa = -(int) \App\Models\CoinEvent::where('user_id', $bot->id)->where('source', 'shop')->sum('amount');
        $this->assertContains($spesa, [400, 280], 'Prezzo pieno o con lo sconto della vetrina.');
        $this->assertSame("comprato oggetto_preferito ({$spesa} monete)", $fatto);
        $this->assertTrue(UserAvatarItem::where('user_id', $bot->id)->whereHas('item', fn ($q) => $q->where('key', 'oggetto_preferito'))->exists());
        $this->assertSame('oggetto_preferito', UserAvatar::where('user_id', $bot->id)->first()->config['equipped'][$preferite[0]]);
        $this->assertSame(0, $bot->tokens()->count());
    }

    public function test_senza_monete_non_compra_nulla(): void
    {
        $bot = $this->bot();
        $wardrobe = app(BotWardrobe::class);
        $wardrobe->saveLook($bot, $wardrobe->randomLook(), now());
        $this->item('qualcosa', ['slot' => $wardrobe->preferredSlots($bot)[0], 'price' => 400]);

        $this->assertNull($wardrobe->shop($bot, now()));
        $this->assertSame(0, (int) $bot->fresh()->coins);
    }

    public function test_il_ritratto_risulta_fatto_quando_cambia_avatar_url(): void
    {
        $bot = $this->bot();
        BotAction::create(['user_id' => $bot->id, 'kind' => 'portrait', 'scheduled_at' => now(), 'status' => 'waiting', 'note' => '']);

        app(BotEngine::class)->tick(now());
        $this->assertSame('waiting', BotAction::where('kind', 'portrait')->value('status'));

        $bot->forceFill(['avatar_url' => 'http://localhost/storage/avatars/x.png'])->save();
        app(BotEngine::class)->tick(now()->addMinutes(10));
        $this->assertSame('done', BotAction::where('kind', 'portrait')->value('status'));
    }

    public function test_il_token_per_il_ritratto_scade_in_mezz_ora(): void
    {
        $bot = $this->bot();

        Artisan::call('app:bots-portrait', ['nickname' => 'bot_look', '--token' => true]);
        $token = trim(Artisan::output());

        $this->assertMatchesRegularExpression('/^\d+\|\S+$/', $token);
        $saved = $bot->tokens()->where('name', 'bot-portrait')->firstOrFail();
        $this->assertTrue($saved->expires_at->between(now()->addMinutes(29), now()->addMinutes(31)));
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/user')->assertOk();
    }
}

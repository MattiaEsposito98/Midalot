<?php

namespace Tests\Feature;

use App\Models\AvatarItem;
use App\Models\ShopEvent;
use App\Models\User;
use App\Services\AvatarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/** Eventi del negozio: sconti a tempo su un gruppo, esclusivi programmati, monete regalo. */
class ShopEventTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    private function item(string $key, array $extra = []): AvatarItem
    {
        return AvatarItem::create(array_merge([
            'key' => $key,
            'name' => ucfirst($key),
            'slot' => 'back',
            'rarity' => 'raro',
            'unlock_level' => null,
            'price' => 400,
            'shop_min_level' => 1,
            'is_exclusive' => false,
            'exclusive_open' => false,
            'is_active' => true,
            'sort_order' => 1,
        ], $extra));
    }

    private function event(array $extra = [], array $sale = [], array $exclusive = []): ShopEvent
    {
        $event = ShopEvent::create(array_merge([
            'name' => 'Settimana dei supereroi',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(3),
            'discount' => 50,
            'gift_coins' => 0,
            'is_active' => true,
        ], $extra));

        $pivot = [];
        foreach ($sale as $i) {
            $pivot[$i->id] = ['role' => 'sale'];
        }
        foreach ($exclusive as $i) {
            $pivot[$i->id] = ['role' => 'exclusive'];
        }
        $event->items()->sync($pivot);
        $event->syncExclusives();

        return $event;
    }

    private function catalogKeys(): array
    {
        return app(AvatarService::class)->catalog()->pluck('price', 'key')->all();
    }

    public function test_gli_oggetti_in_sconto_costano_meno_solo_durante_levento(): void
    {
        $cape = $this->item('mantello_test');
        $this->item('altro_test');
        // Vetrina scelta a mano con un terzo oggetto, cosi' non interferisce con i prezzi.
        $pick = $this->item('in_vetrina_test');
        DB::table('avatar_showcase_picks')->insert(['week_start' => now()->startOfWeek()->toDateString(), 'avatar_item_id' => $pick->id, 'created_at' => now(), 'updated_at' => now()]);
        $event = $this->event([], [$cape]);

        $prices = $this->catalogKeys();
        $this->assertSame(200, $prices['mantello_test']);
        $this->assertSame(400, $prices['altro_test']);

        $event->update(['ends_at' => now()->subMinute()]);
        $this->assertSame(400, (new AvatarService())->catalog()->firstWhere('key', 'mantello_test')['price']);
    }

    public function test_esclusivo_programmato_si_vede_solo_nel_suo_periodo(): void
    {
        $owl = $this->item('gufo_test', ['is_exclusive' => true, 'price' => 600]);
        $event = $this->event(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(5), 'exclusives_until' => now()->addDays(20)], [], [$owl]);

        // Prima dell'inizio: non si vede e non si compra.
        $this->assertArrayNotHasKey('gufo_test', $this->catalogKeys());

        // Durante: in vendita a prezzo pieno (gli esclusivi non hanno sconti).
        $event->update(['starts_at' => now()->subMinute()]);
        $event->syncExclusives();
        $this->assertSame(600, (new AvatarService())->catalog()->firstWhere('key', 'gufo_test')['price']);

        // Sconto finito ma esclusivi ancora in vendita: l'evento resta nel negozio.
        $event->update(['ends_at' => now()->subSecond()]);
        $events = (new AvatarService())->activeEvents();
        $this->assertCount(1, $events);
        $this->assertSame(['gufo_test'], $events[0]['exclusive_keys']);
        $this->assertSame(0, $events[0]['discount']);

        // Dopo la fine degli esclusivi: sparito.
        $event->update(['exclusives_until' => now()->subSecond()]);
        $event->syncExclusives();
        $this->assertArrayNotHasKey('gufo_test', (new AvatarService())->catalog()->pluck('price', 'key')->all());
    }

    public function test_lapi_del_negozio_restituisce_gli_eventi_in_corso(): void
    {
        $user = $this->createUser();
        $cape = $this->item('mantello_test');
        $this->event(['description' => 'Metà prezzo!'], [$cape]);

        $this->actingAs($user, 'sanctum')->getJson('/api/avatar')
            ->assertOk()
            ->assertJsonPath('events.0.name', 'Settimana dei supereroi')
            ->assertJsonPath('events.0.discount', 50)
            ->assertJsonPath('events.0.sale_keys', ['mantello_test']);
    }

    public function test_le_monete_regalo_arrivano_una_sola_volta_a_chi_ha_verificato_lemail(): void
    {
        $a = $this->createUser(['coins' => 10]);
        $b = $this->createUser(['coins' => 0]);
        $unverified = $this->createUser(['coins' => 0, 'email_verified_at' => null]);
        $admin = $this->createAdmin();
        $event = $this->event(['gift_coins' => 100]);

        $this->artisan('app:send-shop-event-gifts')->assertSuccessful();
        $this->artisan('app:send-shop-event-gifts')->assertSuccessful();

        $this->assertSame(110, (int) $a->fresh()->coins);
        $this->assertSame(100, (int) $b->fresh()->coins);
        $this->assertSame(0, (int) $unverified->fresh()->coins);
        $this->assertSame(0, (int) $admin->fresh()->coins);
        $this->assertNotNull($event->fresh()->gift_sent_at);
        $this->assertSame(1, DB::table('prize_awards')->where('user_id', $a->id)->where('kind', 'event')->count());

        $this->actingAs($a, 'sanctum')->getJson('/api/avatar/news')
            ->assertOk()
            ->assertJsonPath('prizes.0.kind', 'event')
            ->assertJsonPath('prizes.0.coins', 100);
    }

    public function test_il_regalo_non_parte_prima_dellinizio(): void
    {
        $user = $this->createUser(['coins' => 0]);
        $this->event(['gift_coins' => 100, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(3)]);

        $this->artisan('app:send-shop-event-gifts')->assertSuccessful();

        $this->assertSame(0, (int) $user->fresh()->coins);
    }

    public function test_ladmin_crea_un_evento_e_gli_esclusivi_si_programmano_da_soli(): void
    {
        $admin = $this->createAdmin();
        $this->item('mantello_test');
        $owl = $this->item('gufo_test', ['is_exclusive' => true, 'price' => 600]);

        $this->actingAs($admin)->post('/admin/negozio/eventi', [
            'name' => 'Settimana dei maghi',
            'icon' => 'bi-magic',
            'starts_at' => '2026-12-25 00:00',
            'ends_at' => '2026-12-31 23:59',
            'exclusives_until' => '2027-01-14 23:59',
            'discount' => 50,
            'gift_coins' => 50,
            'is_active' => '1',
            'sale_items' => ['mantello_test'],
            'exclusive_items' => ['gufo_test'],
        ])->assertRedirect('/admin/negozio/eventi');

        $owl->refresh();
        $this->assertTrue($owl->exclusive_open);
        $this->assertSame('2026-12-25 00:00', $owl->exclusive_from->format('Y-m-d H:i'));
        $this->assertSame('2027-01-14 23:59', $owl->exclusive_until->format('Y-m-d H:i'));

        $this->actingAs($admin)->get('/admin/negozio/eventi')
            ->assertOk()
            ->assertSee('Settimana dei maghi')
            ->assertSee('Mantello_test')
            ->assertSee('Gufo_test');

        // Eliminando l'evento l'esclusivo si chiude.
        $this->actingAs($admin)->delete('/admin/negozio/eventi/'.ShopEvent::first()->id)->assertRedirect();
        $this->assertFalse($owl->fresh()->exclusive_open);
    }

    public function test_un_oggetto_non_puo_essere_sia_in_sconto_sia_esclusivo(): void
    {
        $admin = $this->createAdmin();
        $this->item('gufo_test', ['is_exclusive' => true]);

        $this->actingAs($admin)->post('/admin/negozio/eventi', [
            'name' => 'Prova',
            'starts_at' => '2026-12-25 00:00',
            'ends_at' => '2026-12-31 23:59',
            'discount' => 50,
            'gift_coins' => 0,
            'is_active' => '1',
            'sale_items' => ['gufo_test'],
            'exclusive_items' => ['gufo_test'],
        ])->assertSessionHasErrors('sale_items');

        $this->assertSame(0, ShopEvent::count());
    }

    public function test_la_pagina_di_creazione_si_apre(): void
    {
        $this->item('mantello_test');
        $this->actingAs($this->createAdmin())->get('/admin/negozio/eventi/nuovo')->assertOk()->assertSee('Nuovo evento del negozio');
    }
}

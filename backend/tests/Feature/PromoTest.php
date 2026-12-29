<?php

namespace Tests\Feature;

use App\Models\PromoInteraction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Annuncio di Dimora3D in Home: conteggi anonimi per gli ospiti, click e "Nascondi" per gli utenti. */
class PromoTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/promo/dimora3d';

    private function hits(string $event, string $source): int
    {
        return (int) DB::table('funnel_counts')->where('event', "dimora3d_{$event}")->where('source', $source)->sum('hits');
    }

    private function loginAs(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('react')->plainTextToken);
    }

    public function test_gli_ospiti_si_contano_senza_salvare_chi_sono(): void
    {
        foreach (['vista', 'click', 'chiusa'] as $event) {
            $this->postJson(self::URL, ['event' => $event])->assertNoContent();
            $this->assertSame(1, $this->hits($event, 'ospite'));
        }

        $this->assertSame(0, PromoInteraction::count());
        $this->getJson(self::URL)->assertOk()->assertExactJson(['closed' => false]);
    }

    public function test_di_un_utente_si_sa_se_ha_cliccato_e_se_ha_nascosto(): void
    {
        $user = User::factory()->create();
        $this->loginAs($user);

        $this->getJson(self::URL)->assertExactJson(['closed' => false]);
        $this->postJson(self::URL, ['event' => 'vista'])->assertNoContent();
        $this->assertSame(0, PromoInteraction::count(), 'Vedere l\'annuncio non si salva sull\'utente');

        $this->postJson(self::URL, ['event' => 'click'])->assertNoContent();
        $this->postJson(self::URL, ['event' => 'click'])->assertNoContent();
        $this->getJson(self::URL)->assertExactJson(['closed' => false]);
        $this->postJson(self::URL, ['event' => 'chiusa'])->assertNoContent();
        $this->getJson(self::URL)->assertExactJson(['closed' => true]);

        $row = PromoInteraction::sole();
        $this->assertSame([$user->id, 2], [(int) $row->user_id, $row->clicks]);
        $this->assertNotNull($row->last_clicked_at);
        $this->assertNotNull($row->closed_at);
        $this->assertSame([1, 2, 1], [$this->hits('vista', 'utente'), $this->hits('click', 'utente'), $this->hits('chiusa', 'utente')]);

        $this->loginAs(User::factory()->create())->getJson(self::URL)->assertExactJson(['closed' => false]);
    }

    public function test_dopo_sette_giorni_l_annuncio_ricompare_e_si_puo_nascondere_di_nuovo(): void
    {
        $this->loginAs(User::factory()->create());
        $this->postJson(self::URL, ['event' => 'chiusa'])->assertNoContent();

        $this->travel(6)->days();
        $this->getJson(self::URL)->assertExactJson(['closed' => true]);

        $this->travel(2)->days();
        $this->getJson(self::URL)->assertExactJson(['closed' => false]);

        $this->postJson(self::URL, ['event' => 'chiusa'])->assertNoContent();
        $this->getJson(self::URL)->assertExactJson(['closed' => true]);
        $this->assertSame(1, PromoInteraction::count());
    }

    public function test_admin_e_team_non_si_contano_ma_possono_nasconderlo(): void
    {
        config(['campaigns.excluded_nicknames' => ['collega']]);

        foreach ([User::factory()->create(['is_admin' => true]), User::factory()->create(['nickname' => 'Collega'])] as $user) {
            $this->loginAs($user);
            foreach (['vista', 'click', 'chiusa'] as $event) {
                $this->postJson(self::URL, ['event' => $event])->assertNoContent();
            }
            $this->getJson(self::URL)->assertExactJson(['closed' => true]);
        }

        $this->assertSame(0, DB::table('funnel_counts')->count());
        $this->assertSame(0, (int) PromoInteraction::sum('clicks'));
    }

    public function test_eventi_sconosciuti_rifiutati_e_non_gonfiabili_dal_percorso(): void
    {
        $this->postJson(self::URL, ['event' => 'altro'])->assertStatus(422);
        $this->postJson('/api/funnel', ['event' => 'dimora3d_click'])->assertStatus(422);

        $this->assertSame(0, DB::table('funnel_counts')->count());
    }

    public function test_la_pagina_admin_mostra_chi_ha_cliccato(): void
    {
        $user = User::factory()->create(['nickname' => 'curiosa99']);
        $this->loginAs($user)->postJson(self::URL, ['event' => 'click'])->assertNoContent();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/admin/percorso-visitatori')
            ->assertOk()
            ->assertSee('Annuncio Dimora3D in Home')
            ->assertSee('curiosa99');
    }
}

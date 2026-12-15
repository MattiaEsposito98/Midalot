<?php

namespace Tests\Feature;

use App\Models\AvatarItem;
use App\Models\PrizeCalendar;
use App\Models\User;
use App\Models\UserAvatarItem;
use App\Services\AvatarService;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\BefanaCalendarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/** Calendari a premi: caselle giornaliere, premi per la costanza, pannello admin. */
class PrizeCalendarTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 10:00:00');
        $this->seed([AvatarItemSeeder::class, BefanaCalendarSeeder::class]);
    }

    private function calendar(): PrizeCalendar
    {
        return PrizeCalendar::firstOrFail();
    }

    private function open(User $user, int $position)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/calendar/open', ['position' => $position]);
    }

    /** Apre le caselle indicate, ognuna nel suo giorno. */
    private function play(User $user, array $positions): void
    {
        foreach ($positions as $p) {
            $this->travelTo($this->calendar()->dateOf($p)->setTime(12, 0));
            $this->open($user, $p)->assertOk();
        }
    }

    private function owns(User $user, string $key): bool
    {
        return UserAvatarItem::where('user_id', $user->id)->where('avatar_item_id', AvatarItem::where('key', $key)->value('id'))->exists();
    }

    public function test_la_casella_di_oggi_da_le_monete_una_sola_volta(): void
    {
        $user = $this->createUser(['coins' => 10]);

        $this->open($user, 1)->assertOk()
            ->assertJsonPath('reward.coins', 30)
            ->assertJsonPath('reward.extras', [])
            ->assertJsonPath('coins', 40)
            ->assertJsonPath('calendar.days.0.state', 'opened')
            ->assertJsonPath('calendar.days.0.game.label', "Trova l'Intruso");
        $this->open($user, 1)->assertStatus(422);

        $this->assertSame(40, (int) $user->fresh()->coins);
        $this->assertSame(0, (int) $user->fresh()->xp_total);
    }

    public function test_alcune_caselle_danno_anche_un_oggetto(): void
    {
        $user = $this->createUser(['coins' => 0]);

        $this->getJson('/api/calendar')
            ->assertJsonPath('calendar.days.0.has_item', true)
            ->assertJsonPath('calendar.days.0.item', null)
            ->assertJsonPath('calendar.days.1.has_item', false);

        $this->open($user, 1)->assertOk()
            ->assertJsonPath('reward.item.key', 'befana_scopa')
            ->assertJsonPath('reward.duplicate', false)
            ->assertJsonPath('calendar.days.0.item.name', 'Scopa della Befana');
        $this->assertTrue($this->owns($user, 'befana_scopa'));

        $this->play($user, [2, 5, 8]);
        $this->assertTrue($this->owns($user, 'capodanno_cappellino'));
        $this->assertTrue($this->owns($user, 'befana_scialle'));
    }

    public function test_chi_ha_gia_loggetto_riceve_monete_al_suo_posto(): void
    {
        $user = $this->createUser(['coins' => 0]);
        UserAvatarItem::create(['user_id' => $user->id, 'avatar_item_id' => AvatarItem::where('key', 'befana_scopa')->value('id'), 'source' => 'admin']);

        $this->open($user, 1)->assertOk()
            ->assertJsonPath('reward.coins', 130)
            ->assertJsonPath('reward.duplicate', true);
        $this->assertSame(130, (int) $user->fresh()->coins);
    }

    public function test_si_apre_solo_la_casella_del_giorno(): void
    {
        $user = $this->createUser(['coins' => 0]);

        $this->open($user, 2)->assertStatus(422);
        $this->travelTo('2026-12-29 00:00:01');
        $this->open($user, 1)->assertStatus(422);
        $this->open($user, 2)->assertOk();

        $this->travelTo('2026-12-27 23:59:59');
        $this->open($user, 1)->assertStatus(422);
        $this->travelTo('2027-01-07 00:00:01');
        $this->open($user, 10)->assertStatus(422);

        $this->assertSame(30, (int) $user->fresh()->coins);
    }

    public function test_chi_apre_tutto_riceve_900_monete_calza_e_titolo(): void
    {
        $user = $this->createUser(['coins' => 0]);

        $this->play($user, range(1, 4));
        $this->assertSame(150, (int) $user->fresh()->coins);

        $this->play($user, [5]); // 50 + 100 dei 5 giorni di fila
        $this->assertSame(300, (int) $user->fresh()->coins);
        $this->assertFalse($this->owns($user, 'befana_calza'));

        $this->play($user, [6, 7]);
        $this->assertTrue($this->owns($user, 'befana_calza'));
        $this->assertFalse($this->owns($user, 'titolo_amico_befana'));

        $this->play($user, [8, 9]);
        $this->travelTo('2027-01-06 23:59:00');
        $this->open($user, 10)->assertOk()
            ->assertJsonPath('reward.extras.0.type', 'full')
            ->assertJsonPath('reward.extras.0.coins', 300)
            ->assertJsonPath('reward.extras.0.item.key', 'titolo_amico_befana');

        $this->assertSame(900, (int) $user->fresh()->coins);
        $this->assertTrue($this->owns($user, 'titolo_amico_befana'));
    }

    public function test_con_sette_caselle_sparse_arriva_la_calza_ma_non_i_giorni_di_fila(): void
    {
        $user = $this->createUser(['coins' => 0]);
        $this->play($user, [1, 2, 3, 5, 6, 8, 9]);

        $this->assertTrue($this->owns($user, 'befana_calza'));
        $this->assertSame(30 + 30 + 40 + 50 + 40 + 50 + 70, (int) $user->fresh()->coins);

        $this->getJson('/api/calendar', ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken])
            ->assertOk()
            ->assertJsonPath('calendar.opened_count', 7)
            ->assertJsonPath('calendar.days.3.state', 'missed')
            ->assertJsonPath('calendar.streak.best', 3)
            ->assertJsonPath('calendar.full.possible', false);
    }

    public function test_bot_e_admin_non_partecipano(): void
    {
        $bot = $this->createUser(['coins' => 0]);
        $bot->forceFill(['is_bot' => true])->save();

        $this->open($bot, 1)->assertStatus(422);
        $this->open($this->createAdmin(), 1)->assertStatus(422);
        $this->assertSame(0, $this->calendar()->openings()->count());
    }

    public function test_i_visitatori_vedono_il_calendario_senza_i_premi_delle_caselle(): void
    {
        $this->getJson('/api/calendar')->assertOk()
            ->assertJsonPath('calendar.name', 'Calendario della Befana')
            ->assertJsonPath('calendar.today', 1)
            ->assertJsonPath('calendar.max_coins', 900)
            ->assertJsonPath('calendar.days.0.state', 'today')
            ->assertJsonPath('calendar.days.0.coins', null)
            ->assertJsonPath('calendar.days.9.game', null);
        $this->postJson('/api/calendar/open', ['position' => 1])->assertStatus(401);
    }

    public function test_prima_dellinizio_lo_vede_solo_ladmin_in_anteprima(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $token = fn (User $u) => ['Authorization' => 'Bearer '.$u->createToken('t')->plainTextToken];

        $this->getJson('/api/calendar')->assertOk()->assertJsonPath('calendar', null);
        $this->getJson('/api/calendar', $token($this->createUser()))->assertJsonPath('calendar', null);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/calendar', $token($this->createAdmin()))->assertJsonPath('calendar.preview', true);
    }

    public function test_nei_giorni_di_annuncio_lo_vedono_tutti_ma_non_si_apre(): void
    {
        $this->travelTo('2026-12-25 23:59:59');
        $this->getJson('/api/calendar')->assertJsonPath('calendar', null);

        $this->travelTo('2026-12-26 00:00:01');
        $this->getJson('/api/calendar')->assertOk()
            ->assertJsonPath('calendar.upcoming', true)
            ->assertJsonPath('calendar.preview', false)
            ->assertJsonPath('calendar.today', null)
            ->assertJsonPath('calendar.days.0.state', 'future');
        $this->open($this->createUser(), 1)->assertStatus(422);

        $this->calendar()->update(['announce_days' => 0]);
        $this->travelTo('2026-12-27 12:00:00');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/calendar')->assertJsonPath('calendar', null);

        $this->travelTo('2026-12-28 00:00:01');
        $this->getJson('/api/calendar')->assertJsonPath('calendar.upcoming', false);
    }

    public function test_calza_e_titolo_non_si_vedono_nel_negozio(): void
    {
        $keys = app(AvatarService::class)->catalog($this->createUser())->pluck('key');

        $this->assertNotContains('befana_calza', $keys);
        $this->assertNotContains('titolo_amico_befana', $keys);
    }

    public function test_duplica_crea_una_copia_non_attiva_e_modificabile(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin)->post('/admin/calendari/'.$this->calendar()->id.'/duplica')->assertRedirect();

        $copy = PrizeCalendar::latest('id')->first();
        $this->assertSame('Copia di Calendario della Befana', $copy->name);
        $this->assertFalse($copy->is_active);
        $this->assertSame('2027-01-07', $copy->starts_on->toDateString());
        $this->assertSame(10, $copy->length());
        $this->assertSame(500, (int) $copy->days->sum('coins'));
        $this->assertSame(3, $copy->days->whereNotNull('avatar_item_id')->count());

        // Estate: 24 caselle a cavallo di luglio e agosto.
        $this->actingAs($admin)->put("/admin/calendari/{$copy->id}", $this->form([
            'starts_on' => '2027-07-20',
            'ends_on' => '2027-08-12',
            'days' => array_fill(0, 24, ['coins' => 20, 'game' => 'training']),
        ]))->assertSessionHasNoErrors();

        $copy->refresh()->load('days');
        $this->assertSame(24, $copy->days->count());
        $this->assertSame('2027-08-12', $copy->dateOf(24)->toDateString());

        $this->actingAs($admin)->get('/admin/calendari')->assertOk()->assertSee('Calendario estate')->assertSee('Calendario della Befana');
        $this->actingAs($admin)->get("/admin/calendari/{$copy->id}/modifica")->assertOk();
        $this->actingAs($admin)->get('/admin/calendari/nuovo')->assertOk();
    }

    private function form(array $extra = []): array
    {
        return $extra + [
            'name' => 'Calendario estate',
            'icon' => 'bi-sun-fill',
            'palette' => 'estate',
            'starts_on' => '2027-07-01',
            'ends_on' => '2027-07-03',
            'announce_days' => 3,
            'is_active' => '1',
            'days' => array_fill(0, 3, ['coins' => 20, 'game' => null]),
            'streak_days' => 2,
            'streak_coins' => 50,
            'min_boxes' => 0,
            'min_item_id' => null,
            'full_coins' => 100,
            'full_item_id' => null,
        ];
    }

    public function test_a_calendario_iniziato_date_e_premi_sono_bloccati(): void
    {
        $calendar = $this->calendar();
        $this->actingAs($this->createAdmin())->put("/admin/calendari/{$calendar->id}", $this->form(['name' => 'Nome nuovo', 'full_coins' => 9999]))
            ->assertSessionHasNoErrors();

        $calendar->refresh();
        $this->assertSame('Nome nuovo', $calendar->name);
        $this->assertSame(300, $calendar->full_coins);
        $this->assertSame('2026-12-28', $calendar->starts_on->toDateString());
        $this->assertSame(10, $calendar->days()->count());
    }

    public function test_controlli_del_form_admin(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)->post('/admin/calendari', $this->form(['ends_on' => '2027-07-05']))->assertSessionHasErrors('days');
        $this->actingAs($admin)->post('/admin/calendari', $this->form(['ends_on' => '2027-09-05']))->assertSessionHasErrors('ends_on');
        $this->actingAs($admin)->post('/admin/calendari', $this->form(['streak_days' => 4]))->assertSessionHasErrors('streak_days');
        $this->actingAs($admin)->post('/admin/calendari', $this->form(['min_boxes' => 2]))->assertSessionHasErrors('min_item_id');
        // Stesso oggetto in due caselle.
        $item = AvatarItem::where('key', 'befana_scopa')->value('id');
        $this->actingAs($admin)->post('/admin/calendari', $this->form(['days' => array_fill(0, 3, ['coins' => 20, 'avatar_item_id' => $item])]))->assertSessionHasErrors('days.0.avatar_item_id');
        // Sovrapposto alla Befana.
        $this->actingAs($admin)->post('/admin/calendari', $this->form(['starts_on' => '2027-01-06', 'ends_on' => '2027-01-08']))->assertSessionHasErrors('starts_on');
        $this->assertSame(1, PrizeCalendar::count());

        $this->actingAs($admin)->post('/admin/calendari', $this->form())->assertSessionHasNoErrors();
        $this->assertSame(2, PrizeCalendar::count());
    }

    public function test_un_calendario_con_caselle_aperte_non_si_elimina(): void
    {
        $this->play($this->createUser(), [1]);
        $admin = $this->createAdmin();

        $this->actingAs($admin)->delete('/admin/calendari/'.$this->calendar()->id)->assertSessionHasErrors('calendar');
        $this->assertSame(1, PrizeCalendar::count());

        // Sospeso: le caselle non si aprono piu'.
        $this->actingAs($admin)->post('/admin/calendari/'.$this->calendar()->id.'/toggle');
        $this->open($this->createUser(), 1)->assertStatus(422);
    }
}

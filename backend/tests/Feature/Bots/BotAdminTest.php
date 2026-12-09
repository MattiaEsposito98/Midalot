<?php

namespace Tests\Feature\Bots;

use App\Models\BotAction;
use App\Models\User;
use App\Services\Bots\BotDice;
use App\Services\Bots\BotEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/** Pagina admin /admin/bot: stato dei bot e pausa. */
class BotAdminTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(BotDice::class, new BotDice(9));
    }

    private function bot(): User
    {
        $this->artisan('app:bots-create', ['nickname' => 'bot_admin', 'profile' => 'forte'])->assertExitCode(0);

        return User::where('nickname', 'bot_admin')->firstOrFail();
    }

    public function test_l_admin_vede_i_bot_con_punti_e_agenda(): void
    {
        $bot = $this->bot();
        DB::table('daily_login_bonuses')->insert(['user_id' => $bot->id, 'bonus_date' => now()->toDateString(), 'score' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        BotAction::create(['user_id' => $bot->id, 'kind' => 'oneshot', 'target_id' => 7, 'scheduled_at' => now()->addHours(3)]);

        $this->actingAs($this->createAdmin())->get(route('admin.bots.index'))
            ->assertOk()
            ->assertSee('bot_admin')
            ->assertSee('10,00')
            ->assertSee('One Shot #7')
            ->assertSee('BOTS_ENABLED=false');
    }

    public function test_chi_non_e_admin_non_entra(): void
    {
        $this->actingAs($this->createUser())->get(route('admin.bots.index'))->assertForbidden();
    }

    public function test_in_pausa_il_bot_non_fa_nulla_e_si_puo_riattivare(): void
    {
        $bot = $this->bot();
        $admin = $this->createAdmin();

        $this->actingAs($admin)->patch(route('admin.bots.toggle-pause', $bot))->assertRedirect();
        $this->assertNotNull($bot->fresh()->bot_paused_at);

        app(BotEngine::class)->tick(now());
        $this->assertSame(0, BotAction::where('user_id', $bot->id)->count(), 'In pausa: niente agenda.');

        $this->actingAs($admin)->patch(route('admin.bots.toggle-pause', $bot))->assertRedirect();
        $this->assertNull($bot->fresh()->bot_paused_at);

        app(BotEngine::class)->tick(now());
        $this->assertGreaterThan(0, BotAction::where('user_id', $bot->id)->count());
    }

    public function test_non_si_mette_in_pausa_un_utente_vero(): void
    {
        $utente = $this->createUser();

        $this->actingAs($this->createAdmin())->patch(route('admin.bots.toggle-pause', $utente))->assertNotFound();
        $this->assertNull($utente->fresh()->bot_paused_at);
    }
}

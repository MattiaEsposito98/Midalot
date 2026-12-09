<?php

namespace Tests\Feature;

use App\Models\MidalarioAnnouncement;
use App\Models\MidalarioBadge;
use App\Models\MonthlyBadge;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\MidalarioFinalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Profili gestiti da Midalot (users.is_bot): compaiono nelle classifiche ma
 * non ricevono premi, badge ne' email, e non si contano nelle statistiche.
 * Piano completo in docs/13-piano-bot-classifica.md.
 */
class BotExclusionTest extends TestCase
{
    use RefreshDatabase;

    private function utente(array $attrs = []): User
    {
        return User::factory()->create(array_merge(['is_admin' => false], $attrs));
    }

    private function bot(array $attrs = []): User
    {
        return $this->utente(array_merge(['is_bot' => true], $attrs));
    }

    private function puntiMesePassato(User $u, int $score): void
    {
        $quando = now()->subMonthNoOverflow()->startOfMonth()->addDays(3);

        DB::table('daily_login_bonuses')->insert([
            'user_id' => $u->id,
            'bonus_date' => $quando->toDateString(),
            'score' => $score,
            'created_at' => $quando,
            'updated_at' => $quando,
        ]);
    }

    public function test_un_bot_primo_nel_mese_non_prende_ne_badge_ne_monete(): void
    {
        $bot = $this->bot(['nickname' => 'bot_forte']);
        $primo = $this->utente();
        $secondo = $this->utente();
        $this->puntiMesePassato($bot, 9500);
        $this->puntiMesePassato($primo, 9000);
        $this->puntiMesePassato($secondo, 8000);

        $this->artisan('app:assign-monthly-badges')->assertExitCode(0);

        $this->assertSame(0, (int) $bot->fresh()->coins);
        $this->assertSame(0, MonthlyBadge::where('user_id', $bot->id)->count());
        $this->assertSame(0, DB::table('prize_awards')->where('user_id', $bot->id)->count());

        $this->assertSame(1, MonthlyBadge::where('user_id', $primo->id)->count(), 'Il badge va al primo utente vero.');
        $this->assertSame(1000, (int) $primo->fresh()->coins, 'Il primo utente vero prende il premio del 1° posto.');
        $this->assertSame(600, (int) $secondo->fresh()->coins);
    }

    public function test_un_bot_in_mezzo_non_fa_scalare_i_premi_degli_utenti(): void
    {
        $utenti = [];
        foreach ([9000, 8000, 7000, 6000, 5000] as $score) {
            $utenti[$score] = $this->utente();
            $this->puntiMesePassato($utenti[$score], $score);
        }
        $this->puntiMesePassato($this->bot(), 7500);
        $this->puntiMesePassato($this->bot(), 5500);

        $this->artisan('app:assign-monthly-badges')->assertExitCode(0);

        $attese = [9000 => 1000, 8000 => 600, 7000 => 400, 6000 => 250, 5000 => 150];
        foreach ($attese as $score => $monete) {
            $this->assertSame($monete, (int) $utenti[$score]->fresh()->coins, "Utente con {$score} punti");
        }
        $this->assertSame(5, DB::table('prize_awards')->where('kind', 'monthly')->count());
    }

    public function test_il_bot_resta_visibile_in_classifica_senza_rivelarsi(): void
    {
        $bot = $this->bot(['nickname' => 'bot_medio']);
        $utente = $this->utente();
        DB::table('daily_login_bonuses')->insert([
            ['user_id' => $bot->id, 'bonus_date' => now()->toDateString(), 'score' => 2000, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $utente->id, 'bonus_date' => now()->toDateString(), 'score' => 1000, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $risposta = $this->getJson('/api/leaderboard/monthly')->assertOk();

        $this->assertSame('bot_medio', $risposta->json('results.0.nickname'));
        $this->assertSame(1, $risposta->json('results.0.position'));
        $this->assertStringNotContainsString('is_bot', $risposta->getContent());

        Sanctum::actingAs($bot);
        $this->assertStringNotContainsString('is_bot', $this->getJson('/api/user')->getContent());
    }

    public function test_un_bot_primo_al_midalario_non_prende_ne_badge_ne_monete(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $quiz = Quiz::create([
            'title' => 'Midalario di prova',
            'type' => 'midalario',
            'created_by' => $admin->id,
            'is_active' => true,
            'leaderboard_visible' => true,
            'midalario_status' => 'running',
            'midalario_started_at' => now()->subMinutes(10),
        ]);

        $bot = $this->bot();
        $utente = $this->utente();
        foreach ([[$bot, 9000], [$utente, 8000]] as [$u, $score]) {
            QuizAttempt::create([
                'quiz_id' => $quiz->id,
                'user_id' => $u->id,
                'started_at' => now()->subMinutes(10),
                'completed' => true,
                'finished_at' => now()->subMinutes(9),
                'score' => $score,
                'total_time' => 1000,
                'question_order' => [],
            ]);
        }

        (new MidalarioFinalizer())->finalizeIfNeeded($quiz);

        $this->assertSame(0, (int) $bot->fresh()->coins);
        $this->assertSame(0, MidalarioBadge::where('user_id', $bot->id)->count());
        $this->assertSame(500, (int) $utente->fresh()->coins);
        $this->assertSame(1, MidalarioBadge::where('user_id', $utente->id)->count());
    }

    public function test_nessuna_email_parte_verso_un_bot(): void
    {
        $bot = $this->bot(['email' => 'bot@esempio.invalid']);
        $utente = $this->utente(['email' => 'utente@example.com']);

        Mail::raw('solo al bot', fn ($m) => $m->to($bot->email)->subject('a'));
        Mail::raw('a entrambi', fn ($m) => $m->to([$bot->email, $utente->email])->subject('b'));

        $inviati = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $inviati, 'La mail al solo bot non deve partire.');

        $destinatari = array_map(fn ($a) => $a->getAddress(), $inviati[0]->getOriginalMessage()->getTo());
        $this->assertSame(['utente@example.com'], $destinatari);
    }

    public function test_statistiche_e_invii_di_massa_ignorano_i_bot(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->utente(['midalario_emails' => true]);
        $this->bot(['midalario_emails' => true]);

        $this->assertSame(1, User::humans()->count());
        $this->assertSame(1, MidalarioAnnouncement::recipients()->count());

        $this->actingAs($admin)->get(route('admin.index'))
            ->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['users'] === 1);
    }

    public function test_lutente_non_puo_rendersi_bot_ne_togliersi_dal_flag(): void
    {
        $u = $this->utente();
        $u->fill(['is_bot' => true])->save();

        $this->assertFalse($u->fresh()->is_bot);
    }
}

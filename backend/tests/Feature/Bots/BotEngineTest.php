<?php

namespace Tests\Feature\Bots;

use App\Models\BotAction;
use App\Models\Minigioco;
use App\Models\MinigiocoAttempt;
use App\Models\MinigiocoRound;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\TrainingAttempt;
use App\Models\User;
use App\Services\Bots\BotDice;
use App\Services\Bots\BotEngine;
use App\Services\Bots\BotPlayer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/**
 * Motore dei profili gestiti da Midalot: giocano dalle API vere, con
 * l'agenda del giorno e la regola di taratura sulla classifica mensile.
 */
class BotEngineTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(BotDice::class, new BotDice(42));
        Carbon::setTestNow(Carbon::parse('2026-12-15 21:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bot(string $profile = 'medio', array $override = []): User
    {
        $this->artisan('app:bots-create', ['nickname' => "bot_{$profile}", 'profile' => $profile])->assertExitCode(0);
        if ($override) {
            config(["bots.profiles.{$profile}" => array_merge(config("bots.profiles.{$profile}"), $override)]);
        }

        return User::where('nickname', "bot_{$profile}")->firstOrFail();
    }

    private function oneShot(int $questions = 5): Quiz
    {
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, $questions);

        return $quiz->fresh();
    }

    private function puntiDelMese(User $u, int $score): void
    {
        DB::table('daily_login_bonuses')->insert([
            'user_id' => $u->id,
            'bonus_date' => '2026-12-02',
            'score' => $score,
            'created_at' => '2026-12-02 10:00:00',
            'updated_at' => '2026-12-02 10:00:00',
        ]);
    }

    public function test_il_comando_crea_un_bot_nascosto_e_verificato(): void
    {
        $bot = $this->bot('forte');

        $this->assertTrue($bot->is_bot);
        $this->assertSame('forte', $bot->bot_profile);
        $this->assertNotNull($bot->email_verified_at);
        $this->assertStringEndsWith('.invalid', $bot->email);
        $this->assertArrayNotHasKey('bot_profile', $bot->toArray());
    }

    public function test_il_bot_gioca_un_one_shot_dalle_api_e_finisce_all_orario_scelto(): void
    {
        $bot = $this->bot('forte', ['p_correct' => 1.0]);
        $quiz = $this->oneShot(5);
        $fine = now()->copy();

        $res = app(BotPlayer::class)->playOneShot($bot, $quiz, $fine);

        $attempt = QuizAttempt::where('user_id', $bot->id)->where('quiz_id', $quiz->id)->firstOrFail();
        $this->assertTrue((bool) $attempt->completed);
        $this->assertSame(5, $res['correct']);
        $this->assertSame((int) $attempt->score, $res['score']);
        $this->assertGreaterThanOrEqual(5 * 7000, $res['score']);
        $this->assertSame(5, $attempt->answers()->count());
        $this->assertLessThan(120, abs($attempt->finished_at->diffInSeconds($fine)), 'La partita deve finire vicino all\'orario scelto.');
        $this->assertTrue($attempt->started_at->lt($attempt->finished_at));
        $this->assertSame(0, $bot->tokens()->count(), 'Il token della sessione va revocato.');
        $this->assertTrue(now()->eq($fine), 'L\'orologio simulato va rimesso com\'era.');
    }

    public function test_il_bot_scarso_che_sbaglia_viene_eliminato_come_tutti(): void
    {
        $bot = $this->bot('scarso', ['p_correct' => 0.0, 'timeout_share' => 0.0]);
        $quiz = $this->oneShot(5);

        $res = app(BotPlayer::class)->playOneShot($bot, $quiz, now());

        $this->assertTrue($res['eliminated']);
        $this->assertSame(0, $res['score']);
        $this->assertSame(1, $res['answered']);
    }

    public function test_il_bot_gioca_un_training(): void
    {
        $bot = $this->bot('medio');
        $quiz = $this->createTrainingQuiz(5);

        $res = app(BotPlayer::class)->playTraining($bot, $quiz, now());

        $attempt = TrainingAttempt::where('user_id', $bot->id)->firstOrFail();
        $this->assertTrue((bool) $attempt->completed);
        $this->assertSame(5, $res['total']);
        $this->assertSame(5, $attempt->answers()->count());
    }

    public function test_il_bonus_giornaliero_entra_nella_classifica(): void
    {
        $bot = $this->bot('medio', ['login_prob' => 1.0, 'off_day_prob' => 0.0, 'training_prob' => 0.0]);

        app(BotEngine::class)->tick(Carbon::parse('2026-12-15 06:00:00'));
        $login = BotAction::where('user_id', $bot->id)->where('kind', 'login')->firstOrFail();
        $this->assertSame('pending', $login->status);
        $this->assertGreaterThanOrEqual(7, $login->scheduled_at->hour, 'Niente di notte.');

        app(BotEngine::class)->tick($login->scheduled_at->copy()->addMinutes(5));

        $this->assertSame('done', $login->fresh()->status);
        $this->assertSame(1, DB::table('daily_login_bonuses')->where('user_id', $bot->id)->count());
        $this->getJson('/api/leaderboard/monthly')->assertJsonFragment(['nickname' => 'bot_medio']);
    }

    public function test_un_one_shot_nuovo_si_gioca_tra_2_e_48_ore_in_un_ora_da_persone(): void
    {
        $bot = $this->bot('forte', ['game_quota' => 1.0, 'off_day_prob' => 0.0, 'login_prob' => 0.0, 'training_prob' => 0.0]);
        $quiz = $this->oneShot(3);
        $adesso = Carbon::parse('2026-12-15 10:00:00');

        app(BotEngine::class)->tick($adesso);

        $azione = BotAction::where('user_id', $bot->id)->where('kind', 'oneshot')->firstOrFail();
        $this->assertSame($quiz->id, (int) $azione->target_id);
        $this->assertSame('pending', $azione->status);
        $this->assertTrue($azione->scheduled_at->gte($adesso->copy()->addHours(2)), 'Almeno 2 ore dopo.');
        $this->assertTrue($azione->scheduled_at->lte($adesso->copy()->addHours(72)));
        $this->assertGreaterThanOrEqual(7, $azione->scheduled_at->hour);
        $this->assertSame(0, QuizAttempt::where('user_id', $bot->id)->count(), 'Mai giocato subito.');

        // Al tick dopo l'orario previsto la partita viene giocata.
        app(BotEngine::class)->tick($azione->scheduled_at->copy()->addMinutes(5));
        $this->assertSame('done', $azione->fresh()->status);
        $this->assertSame(1, QuizAttempt::where('user_id', $bot->id)->where('completed', true)->count());
    }

    public function test_con_la_quota_a_zero_il_gioco_viene_saltato(): void
    {
        $bot = $this->bot('scarso', ['game_quota' => 0.0]);
        $this->oneShot(3);

        app(BotEngine::class)->tick();

        $this->assertSame('skipped', BotAction::where('user_id', $bot->id)->where('kind', 'oneshot')->value('status'));
    }

    public function test_il_forte_resta_sotto_il_quinto_utente_se_cinque_sono_attivi(): void
    {
        $bot = $this->bot('forte');
        foreach ([90000, 80000, 70000, 60000, 50000] as $score) {
            $this->puntiDelMese($this->createUser(), $score);
        }

        $engine = app(BotEngine::class);
        $this->assertSame(50000, $engine->ceilingFor($bot, now()));
        $this->assertNull($engine->blockedByLeaderboard($bot, now()));

        $this->puntiDelMese($bot, 50000);
        $this->assertNotNull(app(BotEngine::class)->blockedByLeaderboard($bot, now()), 'Arrivato al quinto, si ferma.');
    }

    public function test_se_gli_attivi_sono_meno_di_cinque_il_forte_puo_salire_fino_al_terzo(): void
    {
        $bot = $this->bot('forte');
        foreach ([90000, 80000, 70000, 60000] as $score) {
            $this->puntiDelMese($this->createUser(), $score);
        }

        $this->assertSame(70000, app(BotEngine::class)->ceilingFor($bot, now()));
    }

    public function test_un_one_shot_bloccato_dalla_classifica_viene_rimandato(): void
    {
        $bot = $this->bot('forte', ['game_quota' => 1.0, 'off_day_prob' => 0.0, 'login_prob' => 0.0, 'training_prob' => 0.0]);
        foreach ([9000, 8000, 7000, 6000, 5000] as $score) {
            $this->puntiDelMese($this->createUser(), $score);
        }
        $this->puntiDelMese($bot, 6000);
        $quiz = $this->oneShot(3);

        BotAction::create(['user_id' => $bot->id, 'kind' => 'oneshot', 'target_id' => $quiz->id, 'scheduled_at' => now()->subMinute()]);
        app(BotEngine::class)->tick();

        $azione = BotAction::where('user_id', $bot->id)->where('kind', 'oneshot')->firstOrFail();
        $this->assertSame('pending', $azione->status);
        $this->assertTrue($azione->scheduled_at->gt(now()));
        $this->assertStringContainsString('rimandato', $azione->note);
        $this->assertSame(0, QuizAttempt::where('user_id', $bot->id)->count());
    }

    public function test_spento_il_comando_non_fa_nulla(): void
    {
        config(['bots.enabled' => false]);
        $this->bot('medio');
        $this->oneShot(3);

        $this->artisan('app:bots-tick')->assertExitCode(0);

        $this->assertSame(0, BotAction::count());
    }

    /**
     * Due settimane simulate (tick ogni 10 minuti): 8 utenti veri che fanno
     * punti ogni giorno, 2 One Shot a settimana da 10 domande. I bot devono
     * fare punti senza mai giocare di notte, e il forte resta sotto il 5°.
     */
    public function test_due_settimane_simulate(): void
    {
        foreach (['torso' => 'maglietta_bianca', 'legs' => 'jeans', 'feet' => 'sneakers'] as $slot => $key) {
            \App\Models\AvatarItem::create(['key' => $key, 'name' => $key, 'slot' => $slot, 'rarity' => 'comune', 'unlock_level' => 1, 'price' => null, 'shop_min_level' => 1, 'is_exclusive' => false, 'exclusive_open' => false, 'is_active' => true, 'sort_order' => 1]);
        }
        $bots = ['scarso' => $this->bot('scarso'), 'medio' => $this->bot('medio'), 'forte' => $this->bot('forte')];
        $umani = collect(range(1, 8))->map(fn () => $this->createUser());
        $dice = new BotDice(7);

        $inizio = Carbon::parse('2026-12-01 00:00:00');
        for ($giorno = 0; $giorno < 14; $giorno++) {
            $oggi = $inizio->copy()->addDays($giorno);
            if (in_array($oggi->dayOfWeek, [1, 4], true)) {
                Carbon::setTestNow($oggi->copy()->setTime(9, 0));
                $quiz = $this->oneShot(10);
                $quiz->forceFill(['disponibile_fino_a' => $oggi->copy()->addDays(6)->setTime(23, 59)])->save();
            }
            if (in_array($oggi->dayOfWeek, [1, 2, 4, 5], true)) {
                Carbon::setTestNow($oggi->copy()->setTime(9, 30));
                $gioco = Minigioco::create(['title' => 'VF '.$giorno, 'tipo' => 'vero_falso', 'created_by' => $umani[0]->id, 'is_active' => true, 'leaderboard_visible' => true, 'max_score' => 50]);
                $gioco->forceFill(['disponibile_fino_a' => $oggi->copy()->addDays(6)->setTime(23, 59)])->save();
                foreach (range(1, 10) as $r) {
                    MinigiocoRound::create(['minigioco_id' => $gioco->id, 'affermazione' => "A{$r}", 'risposta_corretta' => (bool) ($r % 2), 'time_limit_seconds' => 15]);
                }
            }
            foreach ($umani as $i => $u) {
                if ($dice->chance(0.9 - $i * 0.08)) {
                    DB::table('daily_login_bonuses')->insert(['user_id' => $u->id, 'bonus_date' => $oggi->toDateString(), 'score' => 1000 + $dice->int(0, 9000) * (8 - $i), 'created_at' => $oggi->copy()->setTime(12, 0), 'updated_at' => $oggi->copy()->setTime(12, 0)]);
                }
            }
            for ($m = 0; $m < 24 * 60; $m += 10) {
                $t = $oggi->copy()->addMinutes($m);
                Carbon::setTestNow($t);
                app(BotEngine::class)->tick($t);
            }
        }

        $punti = fn (User $u) => (int) DB::table('daily_login_bonuses')->where('user_id', $u->id)->sum('score')
            + (int) QuizAttempt::where('user_id', $u->id)->where('completed', true)->sum('score')
            + (int) MinigiocoAttempt::where('user_id', $u->id)->where('completed', true)->sum('score');
        $umaniOrdinati = $umani->map($punti)->sortDesc()->values();

        fwrite(STDERR, PHP_EOL.'Umani: '.$umaniOrdinati->map(fn ($p) => round($p / 100))->implode(', ').PHP_EOL);
        foreach ($bots as $nome => $bot) {
            fwrite(STDERR, "{$nome}: ".round($punti($bot) / 100).' punti, '.BotAction::where('user_id', $bot->id)->where('status', 'done')->where('kind', '!=', 'day')->count().' azioni'.PHP_EOL);
            $this->assertGreaterThan(0, $punti($bot), "{$nome} deve fare punti.");
        }

        $notturne = BotAction::where('kind', '!=', 'day')->where('status', 'done')->get()->filter(fn ($a) => $a->done_at->hour < 7);
        $this->assertCount(0, $notturne, 'Niente di notte.');
        $this->assertSame(0, QuizAttempt::where('completed', false)->count(), 'Nessuna partita lasciata a meta.');
        $this->assertSame(0, MinigiocoAttempt::where('completed', false)->count(), 'Nessun minigioco lasciato a meta.');
        $this->assertGreaterThan(0, MinigiocoAttempt::whereIn('user_id', collect($bots)->pluck('id'))->count(), 'I bot giocano anche i minigiochi.');
        $this->assertSame(0, BotAction::where('status', 'failed')->count(), 'Nessuna azione fallita.');
    }
}

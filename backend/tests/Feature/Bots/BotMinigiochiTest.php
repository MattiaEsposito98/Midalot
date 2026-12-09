<?php

namespace Tests\Feature\Bots;

use App\Models\BotAction;
use App\Models\Minigioco;
use App\Models\MinigiocoAttempt;
use App\Models\MinigiocoRound;
use App\Models\MinigiocoRoundItem;
use App\Models\User;
use App\Services\Bots\BotDice;
use App\Services\Bots\BotEngine;
use App\Services\Bots\BotMinigiocoPlayer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/** I bot giocano i 4 tipi di minigioco dalle API vere. */
class BotMinigiochiTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(BotDice::class, new BotDice(11));
        Carbon::setTestNow(Carbon::parse('2026-12-15 20:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bot(array $override = []): User
    {
        $this->artisan('app:bots-create', ['nickname' => 'bot_test', 'profile' => 'medio'])->assertExitCode(0);
        config(['bots.profiles.medio' => array_merge(config('bots.profiles.medio'), $override)]);

        return User::where('nickname', 'bot_test')->firstOrFail();
    }

    private function minigioco(string $tipo, int $rounds = 4): Minigioco
    {
        $m = Minigioco::create([
            'title' => "Gioco {$tipo}",
            'tipo' => $tipo,
            'created_by' => $this->createAdmin()->id,
            'is_active' => true,
            'leaderboard_visible' => true,
            'max_score' => 50,
        ]);

        for ($r = 1; $r <= $rounds; $r++) {
            $round = MinigiocoRound::create(match ($tipo) {
                'tastiera_rotta' => ['minigioco_id' => $m->id, 'parola_originale' => "PAROLA{$r}", 'shift' => 2, 'time_limit_seconds' => 30],
                'vero_falso' => ['minigioco_id' => $m->id, 'affermazione' => "Affermazione {$r}", 'risposta_corretta' => $r % 2 === 0, 'spiegazione' => 'Perche\' si.', 'time_limit_seconds' => 15],
                default => ['minigioco_id' => $m->id, 'content_mode' => 'testo', 'time_limit_seconds' => 20],
            });

            if (in_array($tipo, ['salto_temporale', 'trova_intruso'], true)) {
                foreach (range(1, 4) as $ordine) {
                    MinigiocoRoundItem::create([
                        'minigioco_round_id' => $round->id,
                        'ordine' => $ordine,
                        'label' => "Elemento {$ordine}",
                        'is_intruso' => $tipo === 'trova_intruso' && $ordine === 3,
                    ]);
                }
            }
        }

        return $m->fresh();
    }

    public static function tipi(): array
    {
        return array_map(fn ($t) => [$t], BotMinigiocoPlayer::TIPI);
    }

    #[DataProvider('tipi')]
    public function test_il_bot_bravo_risolve_tutti_i_round(string $tipo): void
    {
        $bot = $this->bot(['p_minigioco' => 1.0]);
        $m = $this->minigioco($tipo);

        $res = app(BotMinigiocoPlayer::class)->play($bot, $m, now());

        $attempt = MinigiocoAttempt::where('user_id', $bot->id)->firstOrFail();
        $this->assertTrue((bool) $attempt->completed);
        $this->assertSame(4, $res['correct'], "Tutti i round giusti in {$tipo}");
        $this->assertSame((int) $attempt->score, $res['score']);
        $this->assertGreaterThanOrEqual((int) round(5000 * 0.7), $res['score'], 'Almeno la base di ogni round.');
        $this->assertLessThanOrEqual(5000, $res['score']);
        $this->assertLessThan(120, abs($attempt->finished_at->diffInSeconds(now())));
        $this->assertSame(0, $bot->tokens()->count());
    }

    #[DataProvider('tipi')]
    public function test_il_bot_che_sbaglia_tutto_fa_zero(string $tipo): void
    {
        $bot = $this->bot(['p_minigioco' => 0.0]);
        $m = $this->minigioco($tipo);

        $res = app(BotMinigiocoPlayer::class)->play($bot, $m, now());

        $this->assertSame(0, $res['correct']);
        $this->assertSame(0, $res['score']);
        $this->assertTrue((bool) MinigiocoAttempt::where('user_id', $bot->id)->value('completed'));
    }

    public function test_il_motore_scopre_e_gioca_un_minigioco_nuovo(): void
    {
        $bot = $this->bot(['game_quota' => 1.0, 'off_day_prob' => 0.0, 'login_prob' => 0.0, 'training_prob' => 0.0]);
        $m = $this->minigioco('vero_falso', 5);

        app(BotEngine::class)->tick(now());
        $azione = BotAction::where('user_id', $bot->id)->where('kind', 'minigioco')->firstOrFail();
        $this->assertSame($m->id, (int) $azione->target_id);
        $this->assertTrue($azione->scheduled_at->gte(now()->addHours(2)));

        app(BotEngine::class)->tick($azione->scheduled_at->copy()->addMinutes(3));

        $this->assertSame('done', $azione->fresh()->status);
        $this->assertSame(1, MinigiocoAttempt::where('user_id', $bot->id)->where('completed', true)->count());
        $this->getJson('/api/leaderboard/weekly?week='.$azione->scheduled_at->toDateString())->assertJsonFragment(['nickname' => 'bot_test']);
    }

    public function test_un_tipo_sconosciuto_non_viene_giocato(): void
    {
        $bot = $this->bot(['game_quota' => 1.0]);
        $m = $this->minigioco('vero_falso', 2);
        $m->forceFill(['tipo' => 'gioco_futuro'])->save();

        app(BotEngine::class)->tick(now());

        $this->assertSame(0, BotAction::where('user_id', $bot->id)->where('kind', 'minigioco')->count());
    }
}

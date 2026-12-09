<?php

namespace Tests\Feature\Bots;

use App\Models\BotAction;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use App\Services\Bots\BotDice;
use App\Services\Bots\BotEngine;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/** I bot rispondono alle sfide ricevute come un utente: giocano o rifiutano. */
class BotChallengesTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(BotDice::class, new BotDice(5));
        Carbon::setTestNow(Carbon::parse('2026-12-15 18:00:00'));
        $this->createTrainingQuiz(25);
        config(['bots.profiles.medio' => array_merge(config('bots.profiles.medio'), [
            'off_day_prob' => 0.0, 'login_prob' => 0.0, 'training_prob' => 0.0,
        ])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bot(string $nick = 'bot_sfida'): User
    {
        $this->artisan('app:bots-create', ['nickname' => $nick, 'profile' => 'medio'])->assertExitCode(0);

        return User::where('nickname', $nick)->firstOrFail();
    }

    /** Un utente vero sfida il bot e gioca subito la sua parte. */
    private function sfida(User $bot, string $mode = 'async'): array
    {
        $umano = $this->createUser();
        Sanctum::actingAs($umano);
        $id = $this->postJson('/api/challenges', ['opponent_ids' => [$bot->id], 'mode' => $mode])->assertCreated()->json('id');

        return [$umano, Challenge::findOrFail($id)];
    }

    private function giocaUmano(User $umano, Challenge $challenge): void
    {
        Sanctum::actingAs($umano);
        $domande = $this->postJson("/api/challenges/{$challenge->id}/start")->assertOk()->json('questions');
        foreach ($domande as $d) {
            $this->postJson("/api/challenges/{$challenge->id}/answer", ['question_id' => $d['id'], 'answer_id' => $d['answers'][0]['id'], 'time_taken' => 5000])->assertOk();
        }
        $this->postJson("/api/challenges/{$challenge->id}/finish")->assertOk();
    }

    public function test_il_bot_gioca_una_sfida_differita_qualche_ora_dopo(): void
    {
        Mail::fake();
        config(['bots.challenge_decline_prob' => 0.0]);
        $bot = $this->bot();
        [$umano, $challenge] = $this->sfida($bot);
        $this->giocaUmano($umano, $challenge);

        app(BotEngine::class)->tick(now());
        $azione = BotAction::where('user_id', $bot->id)->where('kind', 'challenge')->firstOrFail();
        $this->assertTrue($azione->scheduled_at->gte(now()->addHours(2)), 'Mai subito.');
        $this->assertTrue($azione->scheduled_at->lt($challenge->expires_at));
        $this->assertSame(0, ChallengeAttempt::where('user_id', $bot->id)->count());

        Carbon::setTestNow($azione->scheduled_at->copy()->addMinutes(4));
        app(BotEngine::class)->tick(now());

        $this->assertSame('done', $azione->fresh()->status);
        $tentativo = ChallengeAttempt::where('user_id', $bot->id)->firstOrFail();
        $this->assertTrue((bool) $tentativo->completed);
        $this->assertSame(7, $tentativo->answers()->count());
        $this->assertSame('completed', $challenge->fresh()->status, 'Con entrambi i giocatori la sfida si chiude.');
        $this->assertSame(0, $bot->tokens()->count());
    }

    public function test_una_sfida_live_il_bot_la_lascia_scadere_e_poi_la_gioca_differita(): void
    {
        Mail::fake();
        config(['bots.challenge_decline_prob' => 0.0]);
        $bot = $this->bot();
        [, $challenge] = $this->sfida($bot, 'live');

        app(BotEngine::class)->tick(now());
        $azione = BotAction::where('user_id', $bot->id)->where('kind', 'challenge')->firstOrFail();
        $this->assertSame('pending', $azione->status, 'La live non scade in 10 minuti per il bot: la giochera\' differita.');
        $this->assertSame('invited', DB::table('challenge_participants')->where('user_id', $bot->id)->value('status'));

        Carbon::setTestNow($azione->scheduled_at->copy()->addMinutes(4));
        app(BotEngine::class)->tick(now());

        $this->assertSame('done', $azione->fresh()->status);
        $this->assertSame('async', $challenge->fresh()->mode);
        $this->assertTrue((bool) ChallengeAttempt::where('user_id', $bot->id)->value('completed'));
    }

    public function test_a_volte_il_bot_rifiuta(): void
    {
        Mail::fake();
        config(['bots.challenge_decline_prob' => 1.0]);
        $bot = $this->bot();
        [, $challenge] = $this->sfida($bot);

        app(BotEngine::class)->tick(now());
        $azione = BotAction::where('user_id', $bot->id)->where('kind', 'challenge')->firstOrFail();
        Carbon::setTestNow($azione->scheduled_at->copy()->addMinutes(4));
        app(BotEngine::class)->tick(now());

        $this->assertSame('rifiutata', $azione->fresh()->note);
        $this->assertSame('declined', $challenge->fresh()->status);
    }

    public function test_sfide_organizzate_con_i_bot_uno_per_stanza(): void
    {
        Mail::fake();
        User::factory()->create(['nickname' => 'midalot', 'is_admin' => true]);
        foreach (range(1, 12) as $_) {
            $this->createUser();
        }
        $bots = collect(['b1', 'b2', 'b3'])->map(fn ($n) => $this->bot($n));

        $this->artisan('app:create-organized-challenges')->assertSuccessful();
        $this->assertSame(0, DB::table('challenge_participants')->whereIn('user_id', $bots->pluck('id'))->count(), 'Senza opzione niente bot.');

        DB::table('challenge_participants')->delete();
        DB::table('challenge_questions')->delete();
        Challenge::query()->delete();

        $this->artisan('app:create-organized-challenges', ['--with-bots' => true])->assertSuccessful();

        foreach (Challenge::all() as $challenge) {
            $ids = $challenge->participants()->pluck('user_id');
            $botsInRoom = $ids->intersect($bots->pluck('id'))->count();
            $this->assertLessThanOrEqual(1, $botsInRoom, 'Al massimo un bot per stanza.');
            $this->assertGreaterThan($botsInRoom, $ids->count(), 'Mai stanze di soli bot.');
            $this->assertLessThanOrEqual(5, $ids->count());
        }
        $this->assertSame(3, DB::table('challenge_participants')->whereIn('user_id', $bots->pluck('id'))->count());
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\Challenge;
use App\Models\ChallengeAnswer;
use App\Models\ChallengeAttempt;
use App\Models\User;
use App\Services\ChallengeLiveTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/**
 * Come per il Midalario (MidalarioLateAnswerTest): un clic negli ultimi
 * istanti arriva al server a domanda gia' scaduta e va accettato entro il
 * margine di latenza.
 */
class ChallengeLiveLateAnswerTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    private Challenge $challenge;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();

        $training = $this->createTrainingQuiz(2);
        $this->player = User::factory()->create();
        $opponent = User::factory()->create();
        $start = now()->startOfSecond();

        $this->challenge = Challenge::forceCreate([
            'challenger_id' => $this->player->id,
            'opponent_id' => $opponent->id,
            'mode' => 'live',
            'status' => 'open',
            'category_ids' => [$training->training_category_id],
            'expires_at' => now()->addHours(72),
            'live_started_at' => $start,
        ]);

        foreach ($training->questions()->orderBy('id')->get() as $i => $question) {
            $this->challenge->questions()->attach($question->id, ['position' => $i + 1]);
        }

        foreach ([$this->player, $opponent] as $user) {
            $this->challenge->participants()->create(['user_id' => $user->id, 'status' => 'accepted', 'accepted_at' => $start]);
            ChallengeAttempt::create(['challenge_id' => $this->challenge->id, 'user_id' => $user->id, 'started_at' => $start, 'completed' => false, 'score' => 0]);
        }

        $this->travelTo($start);
    }

    private function answerFirst()
    {
        $question = $this->challenge->questions()->first();
        $correct = $question->answers()->where('is_correct', true)->first();

        return $this->actingAs($this->player, 'sanctum')
            ->postJson("/api/challenges/{$this->challenge->id}/live/answer", [
                'question_id' => $question->id,
                'answer_id' => $correct->id,
            ]);
    }

    public function test_risposta_arrivata_poco_dopo_la_scadenza_viene_accettata(): void
    {
        // Le domande di prova durano 30 s: la richiesta arriva 400 ms dopo.
        $this->travelTo($this->challenge->live_started_at->copy()->addMilliseconds(30400));

        // Il poll dell'avversario nel frattempo non deve scrivere il timeout.
        $this->actingAs($this->player, 'sanctum')->getJson("/api/challenges/{$this->challenge->id}/live")->assertOk();

        $this->answerFirst()->assertOk();

        $row = ChallengeAnswer::where('is_timeout', false)->first();
        $this->assertNotNull($row);
        $this->assertTrue((bool) $row->is_correct);
        $this->assertSame(30000, (int) $row->time_taken);
    }

    public function test_risposta_oltre_il_margine_viene_rifiutata(): void
    {
        $this->travelTo($this->challenge->live_started_at->copy()
            ->addMilliseconds(30000 + ChallengeLiveTimeline::LATE_GRACE_MS + 100));

        $this->answerFirst()->assertStatus(403);
        $this->assertSame(0, ChallengeAnswer::where('is_timeout', false)->count());
    }
}

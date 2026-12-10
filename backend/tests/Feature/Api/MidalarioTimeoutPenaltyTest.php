<?php

namespace Tests\Feature\Api;

use App\Models\Answer;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizParticipant;
use App\Models\User;
use App\Services\MidalarioFinalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Segnalazione del 10/12/2026 (Midalario 140): chi non rispondeva alla prima
 * domanda perdeva 51 punti, chi la sbagliava 0. Il timeout veniva scritto a
 * fine partita e il 5% calcolato sul punteggio finale. Ora ogni timeout pesa
 * sul punteggio del suo momento, come le risposte sbagliate.
 */
class MidalarioTimeoutPenaltyTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    private User $utente;

    private QuizAttempt $tentativo;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['is_admin' => true]);
        $partenza = now()->startOfSecond();

        $this->quiz = Quiz::create([
            'title' => 'Midalario timeout',
            'type' => 'midalario',
            'created_by' => $admin->id,
            'is_active' => true,
            'leaderboard_visible' => true,
            'midalario_status' => 'running',
            'midalario_started_at' => $partenza,
        ]);

        foreach ([1, 2, 3] as $n) {
            $domanda = Question::create([
                'quiz_id' => $this->quiz->id,
                'question_text' => "Domanda {$n}",
                'time_limit_seconds' => 10,
            ]);
            Answer::create(['question_id' => $domanda->id, 'answer_text' => 'Giusta', 'is_correct' => true]);
            Answer::create(['question_id' => $domanda->id, 'answer_text' => 'Sbagliata', 'is_correct' => false]);
        }

        $this->utente = User::factory()->create(['is_admin' => false]);
        QuizParticipant::create(['quiz_id' => $this->quiz->id, 'user_id' => $this->utente->id]);

        // Ordine personale diverso da quello canonico, come in produzione.
        $ids = $this->quiz->questions()->orderBy('id')->pluck('id')->all();

        $this->tentativo = QuizAttempt::create([
            'quiz_id' => $this->quiz->id,
            'user_id' => $this->utente->id,
            'started_at' => $partenza,
            'completed' => false,
            'score' => 0,
            'question_order' => [$ids[2], $ids[0], $ids[1]],
        ]);
    }

    /** Risponde alla domanda in posizione $posizione, a meta' del suo tempo. */
    private function rispondi(int $posizione, bool $giusta): void
    {
        $this->travelTo($this->quiz->midalario_started_at->copy()->addSeconds($posizione * 10 + 5));

        $domanda = Question::find($this->tentativo->question_order[$posizione]);
        $risposta = $domanda->answers()->where('is_correct', $giusta)->first();

        $this->actingAs($this->utente, 'sanctum')
            ->postJson("/api/midalario/quizzes/{$this->quiz->id}/answer", [
                'question_id' => $domanda->id,
                'answer_id' => $risposta->id,
            ])
            ->assertOk();
    }

    private function riga(int $posizione): QuizAnswer
    {
        return QuizAnswer::where('attempt_id', $this->tentativo->id)
            ->where('question_id', $this->tentativo->question_order[$posizione])
            ->firstOrFail();
    }

    private function chiudi(): void
    {
        $this->travelTo($this->quiz->midalario_started_at->copy()->addSeconds(40));
        (new MidalarioFinalizer())->finalizeIfNeeded($this->quiz->fresh());
    }

    public function test_timeout_alla_prima_domanda_costa_zero_come_un_errore(): void
    {
        $this->rispondi(1, true);
        $this->rispondi(2, true);
        $this->chiudi();

        $this->assertTrue((bool) $this->riga(0)->is_timeout);
        $this->assertSame(0, (int) $this->riga(0)->score);
        $this->assertSame(17000, (int) $this->tentativo->fresh()->score);
    }

    public function test_timeout_in_mezzo_pesa_sul_punteggio_di_quel_momento(): void
    {
        $this->rispondi(0, true);   // 7000 + 1500 = 8500
        $this->rispondi(2, false);  // prima scrive il timeout della posizione 1

        $this->assertSame(-425, (int) $this->riga(1)->score);   // 5% di 8500
        $this->assertSame(-808, (int) $this->riga(2)->score);   // 10% di 8075

        $this->chiudi();
        $this->assertSame(8500 - 425 - 808, (int) $this->tentativo->fresh()->score);
    }

    public function test_timeout_finali_scritti_in_ordine_alla_chiusura(): void
    {
        $this->rispondi(0, true);   // 8500
        $this->chiudi();

        $this->assertSame(-425, (int) $this->riga(1)->score);   // 5% di 8500
        $this->assertSame(-404, (int) $this->riga(2)->score);   // 5% di 8075
        $this->assertSame(8500 - 425 - 404, (int) $this->tentativo->fresh()->score);
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\MidalarioFinalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 10/12/2026: con 30 giocatori la chiusura della partita e' durata circa 8 s
 * (tentativi completati uno alla volta). In quei secondi la classifica
 * mostrava un primo posto provvisorio, poi cambiato. Gli esiti devono
 * comparire solo quando il quiz e' "finished".
 */
class MidalarioResultsHiddenUntilFinishedTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;
    private User $giaChiuso;
    private User $ancoraAperto;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['is_admin' => true]);

        $this->quiz = Quiz::create([
            'title' => 'Midalario in chiusura',
            'type' => 'midalario',
            'created_by' => $admin->id,
            'is_active' => true,
            'leaderboard_visible' => true,
            'midalario_status' => 'running',
            'midalario_started_at' => now()->subMinutes(10),
        ]);

        $this->giaChiuso = $this->giocatore(true, 9000);
        $this->ancoraAperto = $this->giocatore(false, 0);
    }

    private function giocatore(bool $completed, int $score): User
    {
        $utente = User::factory()->create(['is_admin' => false]);
        $this->quiz->participants()->create(['user_id' => $utente->id]);

        QuizAttempt::create([
            'quiz_id' => $this->quiz->id,
            'user_id' => $utente->id,
            'started_at' => now()->subMinutes(10),
            'completed' => $completed,
            'finished_at' => $completed ? now()->subSecond() : null,
            'score' => $score,
            'question_order' => [],
        ]);

        return $utente;
    }

    /** Simula un'altra richiesta che sta ancora chiudendo i tentativi. */
    private function chiusuraInCorso(): void
    {
        Cache::lock("midalario:finalize:{$this->quiz->id}", 30)->get();
    }

    public function test_durante_la_chiusura_la_classifica_non_mostra_risultati_parziali(): void
    {
        $this->chiusuraInCorso();
        Sanctum::actingAs($this->giaChiuso);

        $this->getJson("/api/midalario/quizzes/{$this->quiz->id}/leaderboard")
            ->assertOk()
            ->assertJsonPath('calculating', true)
            ->assertJsonCount(0, 'results');
    }

    public function test_durante_la_chiusura_la_sala_non_mostra_il_punteggio(): void
    {
        $this->chiusuraInCorso();
        Sanctum::actingAs($this->giaChiuso);

        $this->getJson("/api/midalario/quizzes/{$this->quiz->id}/status")
            ->assertOk()
            ->assertJsonPath('status', 'running')
            ->assertJsonPath('completed', false)
            ->assertJsonPath('score', null);

        $this->getJson("/api/midalario/quizzes/{$this->quiz->id}/review")->assertForbidden();
    }

    public function test_a_partita_chiusa_la_classifica_e_completa(): void
    {
        (new MidalarioFinalizer())->finalizeIfNeeded($this->quiz);
        Sanctum::actingAs($this->ancoraAperto);

        $risposta = $this->getJson("/api/midalario/quizzes/{$this->quiz->id}/leaderboard")
            ->assertOk()
            ->assertJsonMissingPath('calculating')
            ->assertJsonCount(2, 'results');

        $this->assertSame($this->giaChiuso->nickname, $risposta->json('results.0.user.nickname'));

        $this->getJson("/api/midalario/quizzes/{$this->quiz->id}/status")
            ->assertJsonPath('status', 'finished')
            ->assertJsonPath('completed', true);
    }
}

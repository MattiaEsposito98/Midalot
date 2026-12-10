<?php

namespace Tests\Feature\Api;

use App\Models\Answer;
use App\Models\MidalarioFocusEvent;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Uscite dalla pagina durante il Midalario (dal 2026-12-10): si registrano
 * per l'admin, senza mai toccare la partita.
 */
class MidalarioFocusTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    private User $admin;

    private User $giocatore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true]);
        $partenza = now()->startOfSecond();

        $this->quiz = Quiz::create([
            'title' => 'Midalario uscite',
            'type' => 'midalario',
            'created_by' => $this->admin->id,
            'is_active' => true,
            'leaderboard_visible' => true,
            'midalario_status' => 'running',
            'midalario_started_at' => $partenza,
        ]);

        foreach ([1, 2] as $n) {
            $domanda = Question::create(['quiz_id' => $this->quiz->id, 'question_text' => "Domanda {$n}", 'time_limit_seconds' => 10]);
            Answer::create(['question_id' => $domanda->id, 'answer_text' => 'Giusta', 'is_correct' => true]);
            Answer::create(['question_id' => $domanda->id, 'answer_text' => 'Sbagliata', 'is_correct' => false]);
        }

        $this->giocatore = User::factory()->create(['is_admin' => false]);
        QuizParticipant::create(['quiz_id' => $this->quiz->id, 'user_id' => $this->giocatore->id]);
        QuizAttempt::create([
            'quiz_id' => $this->quiz->id,
            'user_id' => $this->giocatore->id,
            'started_at' => $partenza,
            'completed' => false,
            'score' => 0,
            'question_order' => $this->quiz->questions()->orderBy('id')->pluck('id')->all(),
        ]);

        // Siamo dentro la seconda domanda.
        $this->travelTo($partenza->copy()->addSeconds(13));
    }

    private function invia(User $utente, array $dati)
    {
        return $this->actingAs($utente, 'sanctum')
            ->postJson("/api/midalario/quizzes/{$this->quiz->id}/focus", $dati);
    }

    public function test_registra_uscita_e_ritorno_con_la_domanda_del_server(): void
    {
        $this->invia($this->giocatore, ['event' => 'leave', 'kind' => 'blur'])->assertNoContent();
        $this->invia($this->giocatore, ['event' => 'return', 'kind' => 'hidden', 'away_ms' => 4200])->assertNoContent();

        $eventi = MidalarioFocusEvent::orderBy('id')->get();
        $this->assertCount(2, $eventi);
        $this->assertSame(1, $eventi[0]->question_index);
        $this->assertNull($eventi[0]->away_ms);
        $this->assertSame(4200, $eventi[1]->away_ms);

        $uscite = MidalarioFocusEvent::pairLeaves($eventi);
        $this->assertCount(1, $uscite);
        $this->assertSame('hidden', $uscite[0]['kind']);
        $this->assertSame(4200, $uscite[0]['away_ms']);
    }

    public function test_non_tocca_il_tentativo_ne_le_risposte(): void
    {
        $this->invia($this->giocatore, ['event' => 'leave', 'kind' => 'hidden'])->assertNoContent();

        $this->assertSame(0, QuizAnswer::count());
        $tentativo = QuizAttempt::first();
        $this->assertSame(0, (int) $tentativo->score);
        $this->assertFalse((bool) $tentativo->completed);
    }

    public function test_ignora_senza_errori_fuori_partita_e_chi_non_e_iscritto(): void
    {
        $estraneo = User::factory()->create(['is_admin' => false]);
        $this->invia($estraneo, ['event' => 'leave', 'kind' => 'hidden'])->assertNoContent();

        $this->quiz->update(['midalario_status' => 'finished']);
        $this->invia($this->giocatore, ['event' => 'leave', 'kind' => 'hidden'])->assertNoContent();

        $this->assertSame(0, MidalarioFocusEvent::count());
    }

    public function test_oltre_il_tetto_non_registra_piu(): void
    {
        for ($i = 0; $i < MidalarioFocusEvent::MAX_PER_USER; $i++) {
            MidalarioFocusEvent::create(['quiz_id' => $this->quiz->id, 'user_id' => $this->giocatore->id, 'event' => 'leave', 'kind' => 'blur', 'created_at' => now()]);
        }

        $this->invia($this->giocatore, ['event' => 'leave', 'kind' => 'hidden'])->assertNoContent();

        $this->assertSame(MidalarioFocusEvent::MAX_PER_USER, MidalarioFocusEvent::count());
    }

    public function test_il_monitor_e_le_risposte_mostrano_le_uscite(): void
    {
        $this->invia($this->giocatore, ['event' => 'leave', 'kind' => 'hidden'])->assertNoContent();
        $this->invia($this->giocatore, ['event' => 'return', 'kind' => 'hidden', 'away_ms' => 3500])->assertNoContent();

        $this->actingAs($this->admin)
            ->get("/admin/midalario/{$this->quiz->id}/monitor")
            ->assertOk()
            ->assertSee('Uscite dalla pagina')
            ->assertSee('3,5s');

        $this->actingAs($this->admin)
            ->get("/admin/midalario/{$this->quiz->id}/participants/{$this->giocatore->id}/answers")
            ->assertOk()
            ->assertSee('altra app')
            ->assertSee('3,5s');
    }
}

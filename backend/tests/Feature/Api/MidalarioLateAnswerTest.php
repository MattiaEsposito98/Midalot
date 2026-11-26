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
use App\Services\MidalarioTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Segnalazione del 26/11/2026: cliccando a 1-2 secondi dalla fine la risposta
 * non veniva accettata. La richiesta arriva al server qualche centinaio di
 * millisecondi dopo il clic, a domanda gia' scaduta: ora c'e' un margine.
 */
class MidalarioLateAnswerTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    private User $utente;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['is_admin' => true]);
        $partenza = now()->startOfSecond();

        $this->quiz = Quiz::create([
            'title' => 'Midalario di test',
            'type' => 'midalario',
            'created_by' => $admin->id,
            'is_active' => true,
            'leaderboard_visible' => true,
            'midalario_status' => 'running',
            'midalario_started_at' => $partenza,
        ]);

        foreach ([1, 2] as $n) {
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

        QuizAttempt::create([
            'quiz_id' => $this->quiz->id,
            'user_id' => $this->utente->id,
            'started_at' => $partenza,
            'completed' => false,
            'score' => 0,
            'question_order' => $this->quiz->questions()->orderBy('id')->pluck('id')->all(),
        ]);

        $this->travelTo($partenza);
    }

    private function rispondi(int $indice)
    {
        $domanda = $this->quiz->questions()->orderBy('id')->get()[$indice];
        $giusta = $domanda->answers()->where('is_correct', true)->first();

        return $this->actingAs($this->utente, 'sanctum')
            ->postJson("/api/midalario/quizzes/{$this->quiz->id}/answer", [
                'question_id' => $domanda->id,
                'answer_id' => $giusta->id,
            ]);
    }

    public function test_risposta_arrivata_poco_dopo_la_scadenza_viene_accettata(): void
    {
        // Domanda 1 scade a +10 s: la richiesta arriva 400 ms dopo.
        $this->travelTo($this->quiz->midalario_started_at->copy()->addMilliseconds(10400));

        $this->rispondi(0)->assertOk()->assertJson(['correct' => true]);

        $riga = QuizAnswer::first();
        // Tempo limitato alla durata della domanda: nessun bonus velocita'.
        $this->assertSame(10000, (int) $riga->time_taken);
        $this->assertSame(7000, (int) $riga->score);
    }

    public function test_risposta_oltre_il_margine_viene_rifiutata(): void
    {
        $this->travelTo($this->quiz->midalario_started_at->copy()
            ->addMilliseconds(10000 + MidalarioTimeline::LATE_GRACE_MS + 100));

        $this->rispondi(0)->assertStatus(422);
        $this->assertSame(0, QuizAnswer::count());
    }

    public function test_nel_margine_si_puo_gia_rispondere_alla_domanda_nuova(): void
    {
        $this->travelTo($this->quiz->midalario_started_at->copy()->addMilliseconds(10400));

        $this->rispondi(1)->assertOk();
    }

    public function test_un_midalario_disattivato_e_di_prova_e_non_assegna_xp_ne_premi(): void
    {
        $this->quiz->update(['is_active' => false]);

        $this->rispondi(0)->assertOk();

        $this->travelTo($this->quiz->midalario_started_at->copy()->addSeconds(30));
        (new MidalarioFinalizer())->finalizeIfNeeded($this->quiz->fresh());

        $this->assertSame('finished', $this->quiz->fresh()->midalario_status);
        $this->assertTrue((bool) QuizAttempt::first()->completed);
        $this->assertSame(0, \App\Models\XpEvent::count());
        $this->assertSame(0, \App\Models\MidalarioBadge::count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('prize_awards')->count());
    }

    public function test_la_partita_si_chiude_solo_dopo_il_margine_dellultima_domanda(): void
    {
        $fine = $this->quiz->midalario_started_at->copy()->addSeconds(20);

        $this->travelTo($fine->copy()->addMilliseconds(300));
        (new MidalarioFinalizer())->finalizeIfNeeded($this->quiz->fresh());
        $this->assertSame('running', $this->quiz->fresh()->midalario_status);

        // L'ultima risposta in ritardo prende il suo posto, non un timeout.
        $this->rispondi(1)->assertOk();

        $this->travelTo($fine->copy()->addMilliseconds(MidalarioTimeline::LATE_GRACE_MS + 100));
        (new MidalarioFinalizer())->finalizeIfNeeded($this->quiz->fresh());
        $this->assertSame('finished', $this->quiz->fresh()->midalario_status);
    }
}

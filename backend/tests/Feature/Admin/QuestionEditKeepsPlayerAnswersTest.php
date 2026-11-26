<?php

namespace Tests\Feature\Admin;

use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/**
 * 26/11/2026: correggere un refuso in una risposta a partita finita ha
 * cancellato (in cascata) le risposte dei giocatori a quella domanda.
 */
class QuestionEditKeepsPlayerAnswersTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    public function test_correggere_le_risposte_non_cancella_quelle_dei_giocatori(): void
    {
        $admin = $this->createAdmin();
        $quiz = $this->createTrainingQuiz(1);
        $question = $quiz->questions()->first();
        $answers = $question->answers()->orderBy('id')->get();
        $player = User::factory()->create();

        $attempt = QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'user_id' => $player->id,
            'started_at' => now(),
            'completed' => true,
            'score' => 9000,
        ]);

        QuizAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'answer_id' => $answers[0]->id,
            'time_taken' => 3000,
            'is_correct' => true,
            'is_timeout' => false,
            'is_wrong' => false,
            'score' => 9000,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.quizzes.questions.update', [$quiz->id, $question->id]), [
                'question_text' => $question->question_text,
                'time_limit_seconds' => 10,
                'answers' => ['Corretta senza refuso', 'Wrong 1', 'Wrong 2', 'Wrong 3'],
                'correct_answer' => 0,
            ])
            ->assertRedirect();

        $this->assertSame(1, QuizAnswer::count(), 'La risposta del giocatore deve restare.');
        $this->assertSame(
            $answers->pluck('id')->all(),
            $question->answers()->orderBy('id')->pluck('id')->all(),
            'Le risposte vanno aggiornate al loro posto, non ricreate.'
        );
        $this->assertSame('Corretta senza refuso', $answers[0]->fresh()->answer_text);
        $this->assertTrue((bool) $answers[0]->fresh()->is_correct);
    }

    public function test_si_puo_ancora_cambiare_la_risposta_giusta(): void
    {
        $admin = $this->createAdmin();
        $quiz = $this->createTrainingQuiz(1);
        $question = $quiz->questions()->first();

        $this->actingAs($admin)
            ->put(route('admin.quizzes.questions.update', [$quiz->id, $question->id]), [
                'question_text' => $question->question_text,
                'time_limit_seconds' => 10,
                'answers' => ['A', 'B', 'C', 'D'],
                'correct_answer' => 2,
            ])
            ->assertRedirect();

        $this->assertSame(['C'], $question->answers()->where('is_correct', true)->pluck('answer_text')->all());
        $this->assertSame(4, $question->answers()->count());
    }
}

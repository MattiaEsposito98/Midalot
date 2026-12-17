<?php

namespace Tests\Feature\Api;

use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

class UserQuizApiTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    public function test_user_sees_open_quizzes_and_only_assigned_restricted_quizzes(): void
    {
        $user = $this->createUser();
        $openQuiz = $this->createAssignedQuiz();
        $assignedRestrictedQuiz = $this->createAssignedQuiz(['restrict_to_specific_users' => true]);
        $unassignedRestrictedQuiz = $this->createAssignedQuiz(['restrict_to_specific_users' => true]);

        $user->quizzes()->attach($assignedRestrictedQuiz);

        $response = $this
            ->actingAs($user, 'sanctum')
            ->getJson('/api/my-quizzes');

        $response->assertOk();

        $ids = collect($response->json('quizzes'))->pluck('id');
        $this->assertTrue($ids->contains($openQuiz->id));
        $this->assertTrue($ids->contains($assignedRestrictedQuiz->id));
        $this->assertFalse($ids->contains($unassignedRestrictedQuiz->id));
    }

    public function test_open_quiz_is_accessible_without_assignment(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();

        $this
            ->actingAs($user, 'sanctum')
            ->getJson("/api/quizzes/{$quiz->id}")
            ->assertOk();
    }

    public function test_unassigned_restricted_quiz_is_forbidden(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz(['restrict_to_specific_users' => true]);

        $this
            ->actingAs($user, 'sanctum')
            ->getJson("/api/quizzes/{$quiz->id}")
            ->assertForbidden();
    }

    /** Risposta alla domanda che il server si aspetta (l'ordine lo decide lui, a caso). */
    private function answerExpected(User $user, int $attemptId, bool $correct, int $timeTaken = 5000, bool $timeout = false)
    {
        $attempt = QuizAttempt::findOrFail($attemptId);
        $answered = QuizAnswer::where('attempt_id', $attemptId)->pluck('question_id')->all();
        $questionId = collect($attempt->question_order)->first(fn ($id) => ! in_array($id, $answered, true));
        $question = \App\Models\Question::with('answers')->findOrFail($questionId);

        $answerId = $timeout ? null : $question->answers->firstWhere('is_correct', $correct)->id;

        return $this->actingAs($user, 'sanctum')->postJson('/api/quiz/answer', [
            'attempt_id' => $attemptId,
            'question_id' => $question->id,
            'answer_id' => $answerId,
            'time_taken' => $timeTaken,
        ]);
    }

    public function test_assigned_quiz_can_be_started_and_completed_once(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 1);
        $user->quizzes()->attach($quiz);

        $attemptId = $this
            ->actingAs($user, 'sanctum')
            ->postJson("/api/quiz/{$quiz->id}/start")
            ->assertCreated()
            ->json('attempt_id');

        // L'ultima risposta giusta chiude da sola il quiz.
        $this->answerExpected($user, $attemptId, true)
            ->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('finished', true)
            ->assertJsonPath('eliminated', false);

        $this->assertTrue((bool) QuizAttempt::find($attemptId)->completed);

        $this
            ->actingAs($user, 'sanctum')
            ->postJson("/api/quiz/{$quiz->id}/start")
            ->assertForbidden();
    }

    public function test_start_manda_una_sola_domanda_senza_la_risposta_giusta(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 3);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/quiz/{$quiz->id}/start")
            ->assertCreated()
            ->assertJsonPath('total_questions', 3)
            ->assertJsonMissingPath('questions');

        $order = QuizAttempt::findOrFail($response->json('attempt_id'))->question_order;
        $this->assertCount(3, $order);
        $this->assertSame($order[0], $response->json('question.id'));
        $this->assertStringNotContainsString('is_correct', $response->getContent());
    }

    public function test_risposta_giusta_manda_la_domanda_successiva_nellordine_del_server(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 3);

        $start = $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->assertCreated();
        $attemptId = $start->json('attempt_id');
        $order = QuizAttempt::findOrFail($attemptId)->question_order;

        $this->answerExpected($user, $attemptId, true)
            ->assertOk()
            ->assertJsonPath('finished', false)
            ->assertJsonPath('next_question.id', $order[1]);
    }

    public function test_le_domande_hanno_lo_stesso_ordine_per_tutti(): void
    {
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 5);
        $expected = $quiz->questions()->orderBy('id')->pluck('id')->all();

        foreach (range(1, 3) as $i) {
            $user = $this->createUser();
            $start = $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->assertCreated();

            $this->assertSame($expected, QuizAttempt::findOrFail($start->json('attempt_id'))->question_order);
            $this->assertSame($expected[0], $start->json('question.id'));
        }
    }

    public function test_la_pausa_della_luce_verde_non_toglie_tempo_alla_domanda_dopo(): void
    {
        // created_at si salva al secondo: si parte da un secondo pieno
        $this->travelTo(now()->startOfSecond());
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 3);

        $start = $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->assertCreated();
        $attemptId = $start->json('attempt_id');

        $this->answerExpected($user, $attemptId, true, 2000)->assertOk();

        // Il browser mostra il verde ~1,1 s poi la domanda dopo, risposta in 3 s:
        // il server vede ~4,1 s ma deve tenere i 3 s dichiarati.
        $this->travel(4100)->milliseconds();
        $this->answerExpected($user, $attemptId, true, 3000)->assertOk();

        $last = QuizAnswer::where('attempt_id', $attemptId)->orderByDesc('id')->first();
        $this->assertSame(3000, (int) $last->time_taken);
    }

    public function test_non_si_puo_rispondere_a_una_domanda_fuori_ordine(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 3);

        $attemptId = $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->json('attempt_id');
        $order = QuizAttempt::findOrFail($attemptId)->question_order;
        $third = \App\Models\Question::with('answers')->findOrFail($order[2]);

        $this->actingAs($user, 'sanctum')->postJson('/api/quiz/answer', [
            'attempt_id' => $attemptId,
            'question_id' => $third->id,
            'answer_id' => $third->answers->first()->id,
            'time_taken' => 1000,
        ])->assertStatus(422);

        $this->assertSame(0, QuizAnswer::where('attempt_id', $attemptId)->count());
    }

    public function test_la_prima_risposta_sbagliata_elimina_e_chiude_il_quiz(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 4);

        $attemptId = $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->json('attempt_id');

        $correctScore = $this->answerExpected($user, $attemptId, true)->assertOk()->json('score');

        $this->answerExpected($user, $attemptId, false)
            ->assertOk()
            ->assertJsonPath('wrong', true)
            ->assertJsonPath('eliminated', true)
            ->assertJsonPath('finished', true)
            ->assertJsonPath('answered', 2)
            ->assertJsonPath('correct_answers', 1)
            ->assertJsonPath('result.score', $correctScore)
            ->assertJsonMissingPath('next_question');

        $attempt = QuizAttempt::findOrFail($attemptId);
        $this->assertTrue($attempt->completed);
        // Nessuna penalita': resta il punteggio delle risposte giuste.
        $this->assertSame($correctScore, (int) $attempt->score);

        // Eliminato: non puo' piu' rispondere ne' ripartire.
        $this->answerExpected($user, $attemptId, true)->assertForbidden();
        $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->assertForbidden();
    }

    public function test_il_tempo_scaduto_elimina_come_una_risposta_sbagliata(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 3);

        $attemptId = $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->json('attempt_id');

        $this->answerExpected($user, $attemptId, true, 5000, true)
            ->assertOk()
            ->assertJsonPath('timeout', true)
            ->assertJsonPath('eliminated', true)
            ->assertJsonPath('finished', true);

        $this->assertTrue((bool) QuizAttempt::findOrFail($attemptId)->completed);
        $this->assertSame(0, (int) QuizAttempt::findOrFail($attemptId)->score);
    }

    public function test_correct_answer_score_preserves_speed_differences_in_hundredths(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 2);
        $quiz->questions()->update(['time_limit_seconds' => 10]);
        $user->quizzes()->attach($quiz);

        $attemptId = $this
            ->actingAs($user, 'sanctum')
            ->postJson("/api/quiz/{$quiz->id}/start")
            ->assertCreated()
            ->json('attempt_id');

        $fasterScore = $this->answerExpected($user, $attemptId, true, 4200)->assertOk()->json('score');
        $slowerScore = $this->answerExpected($user, $attemptId, true, 4900)->assertOk()->json('score');

        $this->assertSame(8740, $fasterScore);
        $this->assertSame(8530, $slowerScore);
        $this->assertGreaterThan($slowerScore, $fasterScore);
    }

    public function test_il_riepilogo_con_le_risposte_e_nascosto_finche_il_quiz_e_aperto(): void
    {
        $user = $this->createUser();
        $quiz = $this->createAssignedQuiz();
        $this->addQuestions($quiz, 1);
        $quiz->update(['disponibile_fino_a' => now()->addDay()]);

        $attemptId = $this->actingAs($user, 'sanctum')->postJson("/api/quiz/{$quiz->id}/start")->json('attempt_id');
        $this->answerExpected($user, $attemptId, true)->assertOk();

        $this->actingAs($user, 'sanctum')->getJson("/api/quizzes/{$quiz->id}/review")->assertForbidden();

        $mine = collect($this->actingAs($user, 'sanctum')->getJson('/api/my-quizzes')->json('quizzes'))->firstWhere('id', $quiz->id);
        $this->assertFalse($mine['review_available']);

        // A quiz scaduto il riepilogo si vede.
        $quiz->update(['disponibile_fino_a' => now()->subMinute()]);

        $this->actingAs($user, 'sanctum')->getJson("/api/quizzes/{$quiz->id}/review")
            ->assertOk()
            ->assertJsonCount(1, 'questions');
    }
}

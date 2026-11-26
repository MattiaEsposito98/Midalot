<?php

namespace Tests\Feature\Admin;

use App\Models\Answer;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MidalarioQuestionsSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_mostra_per_ogni_domanda_le_risposte_di_tutti_i_giocatori(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $quiz = Quiz::create([
            'title' => 'Midalario Marvel',
            'type' => 'midalario',
            'created_by' => $admin->id,
            'is_active' => true,
            'leaderboard_visible' => true,
            'midalario_status' => 'finished',
        ]);
        $question = Question::create(['quiz_id' => $quiz->id, 'question_text' => 'Primo amore di Peter Parker?', 'time_limit_seconds' => 10]);
        $giusta = Answer::create(['question_id' => $question->id, 'answer_text' => 'Gwen Stacy', 'is_correct' => true]);
        $sbagliata = Answer::create(['question_id' => $question->id, 'answer_text' => 'Mary Jane', 'is_correct' => false]);

        foreach ([['anna', $giusta, 8500], ['bruno', $sbagliata, -500], ['carla', null, 0]] as [$nick, $answer, $score]) {
            $user = User::factory()->create(['nickname' => $nick]);
            $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $user->id, 'started_at' => now(), 'completed' => true, 'score' => $score]);
            QuizAnswer::create([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'answer_id' => $answer?->id,
                'time_taken' => $answer ? 5000 : 10000,
                'is_correct' => $answer?->is_correct ?? false,
                'is_timeout' => $answer === null,
                'is_wrong' => $answer !== null && ! $answer->is_correct,
                'score' => $score,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.midalario.questions-summary', $quiz))
            ->assertOk()
            ->assertSeeInOrder(['Primo amore di Peter Parker?', 'Gwen Stacy', '1 giuste', '1 sbagliate', '1 tempo scaduto'])
            ->assertSeeInOrder(['anna', 'bruno', 'carla'])
            ->assertSee('85,00')
            ->assertSee('Mary Jane');
    }

    public function test_un_utente_normale_non_vede_il_riepilogo(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $quiz = Quiz::create(['title' => 'M', 'type' => 'midalario', 'created_by' => $admin->id, 'is_active' => true, 'midalario_status' => 'open']);

        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get(route('admin.midalario.questions-summary', $quiz))
            ->assertStatus(403);
    }
}

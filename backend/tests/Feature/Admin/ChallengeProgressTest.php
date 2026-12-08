<?php

namespace Tests\Feature\Admin;

use App\Models\Challenge;
use App\Models\ChallengeAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/** Nel pannello admin delle sfide si vede a che punto e' chi ha iniziato e non ha finito. */
class ChallengeProgressTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    private function openChallengeWithStartedPlayer(): array
    {
        $training = $this->createTrainingQuiz(10);
        $organizer = $this->createUser();
        $started = $this->createUser(['nickname' => 'giocatore_fermo']);
        $waiting = $this->createUser(['nickname' => 'giocatore_in_attesa']);

        $challenge = Challenge::forceCreate([
            'challenger_id' => $organizer->id,
            'opponent_id' => $started->id,
            'mode' => 'async',
            'status' => 'open',
            'category_ids' => [$training->training_category_id],
            'expires_at' => now()->addHours(72),
        ]);
        $challenge->participants()->create(['user_id' => $started->id, 'status' => 'accepted', 'accepted_at' => now()]);
        $challenge->participants()->create(['user_id' => $waiting->id, 'status' => 'invited']);

        $attempt = $challenge->attempts()->create([
            'user_id' => $started->id,
            'started_at' => now()->subMinutes(30),
            'score' => 0,
            'total_time' => 0,
            'correct_answers' => 0,
            'completed' => false,
        ]);

        return [$challenge, $attempt, $training];
    }

    public function test_lelenco_mostra_quante_risposte_ha_dato_chi_ha_iniziato(): void
    {
        [$challenge, $attempt, $training] = $this->openChallengeWithStartedPlayer();
        $admin = $this->createAdmin();

        // Appena premuto "Inizia": nessuna risposta.
        $this->actingAs($admin)->get('/admin/challenges')
            ->assertOk()
            ->assertSee('giocatore_fermo')
            ->assertSee('ha iniziato 0/7')
            ->assertSee('giocatore_in_attesa')
            ->assertSee('invitato');

        foreach ($training->questions()->take(2)->get() as $question) {
            ChallengeAnswer::create([
                'challenge_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'answer_id' => null,
                'time_taken' => 1000,
                'is_correct' => false,
                'is_timeout' => true,
                'is_wrong' => false,
                'score' => 0,
            ]);
        }

        $this->actingAs($admin)->get('/admin/challenges')
            ->assertOk()
            ->assertSee('ha iniziato 2/7');
    }

    public function test_il_dettaglio_mostra_risposte_date_e_ultima_attivita(): void
    {
        [$challenge] = $this->openChallengeWithStartedPlayer();
        $admin = $this->createAdmin();

        $this->actingAs($admin)->get("/admin/challenges/{$challenge->id}")
            ->assertOk()
            ->assertSee('In corso')
            ->assertSee('0 / 0 risposte')
            ->assertSee('ultima attività');
    }
}

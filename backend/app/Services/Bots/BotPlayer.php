<?php

namespace App\Services\Bots;

use App\Models\Answer;
use App\Models\Challenge;
use App\Models\Quiz;
use App\Models\User;
use Carbon\Carbon;

/**
 * Gioca davvero le partite di un bot, attraverso le API degli utenti, con
 * l'abilita' del suo profilo (config/bots.php): probabilita' di risposta
 * giusta, tempi di risposta, pause tra le domande.
 *
 * Ogni partita e' simulata "all'indietro": si stima quanto dura e la si fa
 * iniziare in modo che finisca circa all'istante richiesto ($finishAt).
 */
class BotPlayer
{
    public function __construct(private BotDice $dice)
    {
    }

    public static function profile(User $bot): array
    {
        return (array) config('bots.profiles.'.$bot->bot_profile, config('bots.profiles.medio'));
    }

    /** Bonus giornaliero, come all'apertura dell'app. */
    public function dailyBonus(User $bot, Carbon $at): bool
    {
        return (new BotApi($bot))->session(function (BotApi $api) use ($at) {
            $api->at($at);

            return (bool) ($api->post('/daily-bonus')['granted'] ?? false);
        });
    }

    /**
     * Quiz One Shot a eliminazione: domanda per domanda finche' sbaglia o finisce.
     *
     * @return array{score:int, answered:int, correct:int, eliminated:bool}
     */
    public function playOneShot(User $bot, Quiz $quiz, Carbon $finishAt): array
    {
        $profile = self::profile($bot);

        // Quante risposte giuste di fila: decide in anticipo per stimare la durata.
        $total = $quiz->questions()->count();
        $streak = 0;
        while ($streak < $total && $this->dice->chance($profile['p_correct'])) {
            $streak++;
        }
        $answers = min($total, $streak + 1);
        $avgLimitMs = (int) round(($quiz->questions()->avg('time_limit_seconds') ?: 30) * 1000);
        $start = $finishAt->copy()->subMilliseconds($answers * ($avgLimitMs * 0.5 + 900) + 4000);

        return (new BotApi($bot))->session(function (BotApi $api) use ($quiz, $start, $streak, $profile) {
            $clock = $start->copy();
            $api->at($clock);
            $res = $api->post("/quiz/{$quiz->id}/start");

            $attemptId = $res['attempt_id'];
            $question = $res['question'];
            $answered = 0;
            $score = 0;

            while ($question) {
                $correct = $answered < $streak;
                [$answerId, $timeMs] = $this->chooseAnswer($question, $correct, $profile);

                $clock->addMilliseconds($timeMs + $this->dice->int(...config('bots.gap_ms.oneshot')));
                $api->at($clock);
                $out = $api->post('/quiz/answer', [
                    'attempt_id' => $attemptId,
                    'question_id' => $question['id'],
                    'answer_id' => $answerId,
                    'time_taken' => $timeMs,
                ]);

                $answered++;
                $score += (int) ($out['score'] ?? 0);

                if (! empty($out['finished'])) {
                    return [
                        'score' => (int) ($out['result']['score'] ?? $score),
                        'answered' => $answered,
                        'correct' => (int) ($out['correct_answers'] ?? 0),
                        'eliminated' => (bool) ($out['eliminated'] ?? false),
                    ];
                }

                $question = $out['next_question'] ?? null;
            }

            return ['score' => $score, 'answered' => $answered, 'correct' => $answered, 'eliminated' => false];
        });
    }

    /**
     * Una sessione di Training (non conta nella classifica premi).
     *
     * @return array{score:int, correct:int, total:int}
     */
    public function playTraining(User $bot, Quiz $quiz, Carbon $finishAt): array
    {
        $profile = self::profile($bot);
        $count = max(1, (int) $quiz->training_question_mode ?: 5);
        $avgLimitMs = (int) round(($quiz->questions()->avg('time_limit_seconds') ?: 30) * 1000);
        $start = $finishAt->copy()->subMilliseconds($count * ($avgLimitMs * 0.5 + 2300) + 4000);

        return (new BotApi($bot))->session(function (BotApi $api) use ($quiz, $start, $profile) {
            $clock = $start->copy();
            $api->at($clock);
            $res = $api->post("/training/quizzes/{$quiz->id}/start");

            $attemptId = $res['attempt_id'];
            $correctCount = 0;

            foreach ($res['quiz']['questions'] as $question) {
                $correct = $this->dice->chance($profile['p_correct']);
                [$answerId, $timeMs] = $this->chooseAnswer($question, $correct, $profile);
                $correctCount += $correct ? 1 : 0;

                $clock->addMilliseconds($timeMs + $this->dice->int(...config('bots.gap_ms.training')));
                $api->at($clock);
                $api->post('/training/answer', [
                    'attempt_id' => $attemptId,
                    'question_id' => $question['id'],
                    'answer_id' => $answerId,
                    'time_taken' => $timeMs,
                ]);
            }

            $clock->addMilliseconds($this->dice->int(800, 2000));
            $api->at($clock);
            $out = $api->post('/training/finish', ['attempt_id' => $attemptId]);

            return [
                'score' => (int) ($out['score'] ?? 0),
                'correct' => $correctCount,
                'total' => count($res['quiz']['questions']),
            ];
        });
    }

    /**
     * Sfida differita ricevuta: 7 domande dei Training, senza sapere l'esito
     * (come gli utenti). Una sfida live non accettata diventa differita da
     * sola dopo 10 minuti: e' quello che succede se il bot "non risponde".
     *
     * @return array{correct:int, total:int, status:string}
     */
    public function playChallenge(User $bot, Challenge $challenge, Carbon $finishAt): array
    {
        $profile = self::profile($bot);
        $avgLimitMs = (int) round(($challenge->questions()->avg('time_limit_seconds') ?: 30) * 1000);
        $count = max(1, $challenge->questions()->count());
        $start = $finishAt->copy()->subMilliseconds($count * ($avgLimitMs * 0.5 + 900) + 4000);

        return (new BotApi($bot))->session(function (BotApi $api) use ($challenge, $start, $profile) {
            $clock = $start->copy();
            $api->at($clock);
            $res = $api->post("/challenges/{$challenge->id}/start");
            $done = $res['answered_question_ids'] ?? [];
            $correctCount = 0;

            foreach ($res['questions'] as $question) {
                if (in_array($question['id'], $done)) {
                    continue;
                }
                $correct = $this->dice->chance($profile['p_correct']);
                [$answerId, $timeMs] = $this->chooseAnswer($question, $correct, $profile);
                $correctCount += $correct ? 1 : 0;

                $clock->addMilliseconds($timeMs + $this->dice->int(...config('bots.gap_ms.oneshot')));
                $api->at($clock);
                $api->post("/challenges/{$challenge->id}/answer", [
                    'question_id' => $question['id'],
                    'answer_id' => $answerId,
                    'time_taken' => $timeMs,
                ]);
            }

            $clock->addMilliseconds($this->dice->int(600, 1500));
            $api->at($clock);
            $api->post("/challenges/{$challenge->id}/finish");

            return [
                'correct' => $correctCount,
                'total' => count($res['questions']),
                'status' => (string) $challenge->fresh()->status,
            ];
        });
    }

    /** Rifiuta una sfida ricevuta (come il pulsante "Rifiuta"). */
    public function declineChallenge(User $bot, Challenge $challenge, Carbon $at): void
    {
        (new BotApi($bot))->session(function (BotApi $api) use ($challenge, $at) {
            $api->at($at);
            $api->post("/challenges/{$challenge->id}/decline");
        });
    }

    /**
     * Risposta e tempo (ms) per una domanda. Se deve sbagliare, a volte lascia
     * scadere il tempo invece di scegliere una risposta sbagliata.
     *
     * @return array{0: int|null, 1: int}
     */
    private function chooseAnswer(array $question, bool $correct, array $profile): array
    {
        $limitMs = (int) ($question['time_limit_seconds'] ?? 30) * 1000;
        [$min, $max] = $profile['answer_time'];

        if ($correct) {
            $timeMs = (int) round($limitMs * $this->dice->between($min, $max));

            return [$this->correctAnswerId($question['id']), max(1500, min($limitMs, $timeMs))];
        }

        if ($this->dice->chance($profile['timeout_share'])) {
            return [null, $limitMs];
        }

        $correctId = $this->correctAnswerId($question['id']);
        $wrong = array_values(array_filter(
            array_column($question['answers'] ?? [], 'id'),
            fn ($id) => (int) $id !== $correctId
        ));
        $timeMs = (int) round($limitMs * min(0.95, $this->dice->between($min + 0.1, $max + 0.15)));

        return [$wrong ? (int) $this->dice->pick($wrong) : null, max(1500, min($limitMs, $timeMs))];
    }

    private function correctAnswerId(int $questionId): ?int
    {
        $id = Answer::where('question_id', $questionId)->where('is_correct', true)->value('id');

        return $id === null ? null : (int) $id;
    }
}

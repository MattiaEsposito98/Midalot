<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Services\AnswerTimer;
use App\Services\XpService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class QuizPlayController extends Controller
{
    private const CORRECT_ANSWER_BASE_SCORE = 7000;

    private const MAX_SPEED_BONUS = 3000;

    /**
     * Pausa in piu' (oltre ai 250ms standard) in cui il browser mostra la
     * risposta giusta in verde prima della domanda dopo: il server non deve
     * contarla nel tempo della domanda successiva.
     */
    public const CORRECT_FEEDBACK_PAUSE_MS = 900;

    public function start(Request $request, Quiz $quiz)
    {
        // Solo Quiz One Shot: senza questo controllo si potrebbe avviare un
        // tentativo su un quiz Midalario senza essersi mai iscritti.
        abort_unless($quiz->type === 'assigned', 404);

        $user = $request->user();

        if ($quiz->restrict_to_specific_users && ! $user->quizzes()->where('quiz_id', $quiz->id)->exists()) {
            return response()->json([
                'message' => 'Quiz non assegnato',
            ], 403);
        }

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->first();

        if ($attempt && !$attempt->completed) {
            $attempt->finalizeWithAccumulatedScore();
        }

        if ($attempt && (bool) $attempt->completed === true) {
            return response()->json([
                'message' => 'Il quiz è stato interrotto o già completato: il punteggio accumulato è stato salvato e non è più riprendibile.',
                'attempt_id' => $attempt->id,
                'completed' => true,
                'score' => $attempt->score,
            ], 403);
        }

        if (! $quiz->isPlayable()) {
            return response()->json([
                'message' => 'Questo quiz è scaduto e non è stato completato',
            ], 403);
        }

        // Ordine delle domande uguale per tutti (quello in cui l'admin le ha
        // aggiunte), cosi' la gara e' alla pari. Il browser riceve UNA domanda
        // alla volta (chi viene eliminato non vede le altre).
        $order = $quiz->questions()->orderBy('id')->pluck('id')->all();

        if (count($order) === 0) {
            return response()->json(['message' => 'Questo quiz non ha domande'], 403);
        }

        $attempt = QuizAttempt::create([
            'quiz_id' => $quiz->id,
            'user_id' => $user->id,
            'started_at' => now(),
            'completed' => false,
            'score' => 0,
            'question_order' => $order,
        ]);

        return response()->json([
            'message' => 'Quiz avviato',
            'attempt_id' => $attempt->id,
            'completed' => false,
            'total_questions' => count($order),
            'question' => UserQuizController::playQuestion(Question::findOrFail($order[0])),
        ], 201);
    }

    public function submitAnswer(Request $request)
    {
        $request->validate([
            'attempt_id' => 'required|exists:quiz_attempts,id',
            'question_id' => 'required|exists:questions,id',
            'answer_id' => 'nullable|exists:answers,id',
            'time_taken' => 'required|integer|min:0',
        ]);

        $user = $request->user();

        $attempt = QuizAttempt::findOrFail($request->attempt_id);

        if ((int) $attempt->user_id !== (int) $user->id) {
            return response()->json([
                'message' => 'Tentativo non valido',
            ], 403);
        }

        // Solo Quiz One Shot: i tentativi del Midalario hanno le loro rotte con la
        // finestra di tempo live; da qui si potrebbe rispondere fuori finestra.
        if ($attempt->quiz?->type !== 'assigned') {
            return response()->json([
                'message' => 'Tentativo non valido',
            ], 404);
        }

        if ((bool) $attempt->completed === true) {
            return response()->json([
                'message' => 'Quiz già completato',
            ], 403);
        }

        $question = Question::findOrFail($request->question_id);

        if ((int) $question->quiz_id !== (int) $attempt->quiz_id) {
            return response()->json([
                'message' => 'Domanda non valida per questo quiz',
            ], 422);
        }

        $alreadyAnswered = QuizAnswer::where('attempt_id', $attempt->id)
            ->where('question_id', $question->id)
            ->exists();

        if ($alreadyAnswered) {
            return response()->json([
                'message' => 'Hai già risposto a questa domanda',
            ], 403);
        }

        // Si risponde nell'ordine deciso dal server, una domanda alla volta.
        $order = $attempt->question_order ?: $attempt->quiz->questions()->orderBy('id')->pluck('id')->all();
        $answeredIds = QuizAnswer::where('attempt_id', $attempt->id)->pluck('question_id')->all();
        $expectedId = collect($order)->first(fn ($id) => ! in_array($id, $answeredIds, true));

        if ($expectedId === null || (int) $expectedId !== (int) $question->id) {
            return response()->json([
                'message' => 'Domanda non valida in questo punto del quiz',
            ], 422);
        }

        $maxTimeMs = (int) $question->time_limit_seconds * 1000;

        // Il tempo non puo' essere deciso solo dal client: si parte dall'ultimo
        // istante osservato dal server per questo tentativo.
        $lastAnsweredAt = QuizAnswer::where('attempt_id', $attempt->id)->max('created_at');
        $lastEventAt = $lastAnsweredAt ? Carbon::parse($lastAnsweredAt) : $attempt->started_at;

        $timeTaken = AnswerTimer::resolve((int) $request->time_taken, $lastEventAt, $maxTimeMs, $lastAnsweredAt ? self::CORRECT_FEEDBACK_PAUSE_MS : 0);

        // Fuori tempo (oltre il limite + tolleranza): vale come tempo scaduto.
        if (AnswerTimer::isLate($lastEventAt, $maxTimeMs)) {
            $request->merge(['answer_id' => null]);
        }

        $answerId = null;
        $isCorrect = false;
        $isTimeout = false;
        $isWrong = false;
        $score = 0;

        if ($request->answer_id === null) {
            $isTimeout = true;
        } else {
            $answer = Answer::where('id', $request->answer_id)
                ->where('question_id', $question->id)
                ->first();

            if (! $answer) {
                return response()->json([
                    'message' => 'Risposta non valida',
                ], 422);
            }

            $answerId = $answer->id;
            $isCorrect = (bool) $answer->is_correct;

            if ($isCorrect) {
                $speedBonus = (int) round((($maxTimeMs - $timeTaken) / $maxTimeMs) * self::MAX_SPEED_BONUS);
                $score = self::CORRECT_ANSWER_BASE_SCORE + $speedBonus;
            } else {
                $isWrong = true;
            }
        }

        // Il controllo $alreadyAnswered qui sopra non e' atomico: richieste
        // parallele sulla stessa domanda lo superano tutte. L'indice univoco
        // su (attempt_id, question_id) e' la vera difesa, questo catch
        // trasforma la violazione nella stessa risposta del controllo.
        try {
            QuizAnswer::create([
                'attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'answer_id' => $answerId,
                'time_taken' => $timeTaken,
                'is_correct' => $isCorrect,
                'is_timeout' => $isTimeout,
                'is_wrong' => $isWrong,
                'score' => $score,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Hai già risposto a questa domanda',
            ], 403);
        }

        // Risposta sbagliata o tempo scaduto: eliminato, il quiz finisce qui col
        // punteggio delle risposte giuste date fino a quel momento.
        $eliminated = ! $isCorrect;
        $remaining = collect($order)
            ->reject(fn ($id) => in_array($id, [...$answeredIds, $question->id], true))
            ->values();

        if ($eliminated || $remaining->isEmpty()) {
            $closed = $this->closeAttempt($attempt, $user->id);

            return response()->json([
                'correct' => $isCorrect,
                'wrong' => $isWrong,
                'timeout' => $isTimeout,
                'score' => $score,
                'eliminated' => $eliminated,
                'finished' => true,
                'answered' => count($answeredIds) + 1,
                'correct_answers' => $closed['correct_answers'],
                'total_questions' => count($order),
                'result' => $closed,
            ]);
        }

        return response()->json([
            'correct' => true,
            'wrong' => false,
            'timeout' => false,
            'score' => $score,
            'eliminated' => false,
            'finished' => false,
            'next_question' => UserQuizController::playQuestion(Question::findOrFail($remaining->first())),
        ]);
    }

    public function finishQuiz(Request $request)
    {
        $request->validate([
            'attempt_id' => 'required|exists:quiz_attempts,id',
        ]);

        $user = $request->user();
        $attempt = QuizAttempt::findOrFail($request->attempt_id);

        if ((int) $attempt->user_id !== (int) $user->id) {
            return response()->json([
                'message' => 'Tentativo non valido',
            ], 403);
        }

        // Solo Quiz One Shot: i tentativi del Midalario hanno le loro rotte con la
        // finestra di tempo live; da qui si potrebbe rispondere fuori finestra.
        if ($attempt->quiz?->type !== 'assigned') {
            return response()->json([
                'message' => 'Tentativo non valido',
            ], 404);
        }

        if ($attempt->completed) {
            return response()->json([
                'message' => 'Quiz già completato',
            ], 403);
        }

        $closed = $this->closeAttempt($attempt, $user->id);

        return response()->json([
            'score' => $closed['score'],
            'xp_awarded' => $closed['xp_awarded'],
            'xp' => $closed['xp'],
        ]);
    }

    /**
     * Chiude il tentativo (punteggio, tempo, XP). Idempotente: se e' gia'
     * chiuso restituisce i dati salvati senza dare altri XP.
     *
     * @return array{score:int, xp_awarded:int, xp:mixed, correct_answers:int}
     */
    private function closeAttempt(QuizAttempt $attempt, int $userId): array
    {
        return DB::transaction(function () use ($attempt, $userId) {
            $locked = QuizAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            $correct = (int) QuizAnswer::where('attempt_id', $locked->id)->where('is_correct', true)->count();

            if ($locked->completed) {
                return ['score' => (int) $locked->score, 'xp_awarded' => 0, 'xp' => null, 'correct_answers' => $correct];
            }

            $totalScore = (int) QuizAnswer::where('attempt_id', $locked->id)->sum('score');
            $totalTime = (int) QuizAnswer::where('attempt_id', $locked->id)->sum('time_taken');

            $locked->update([
                'score' => $totalScore,
                'total_time' => $totalTime,
                'completed' => true,
                'finished_at' => now(),
            ]);

            $maxScore = $locked->quiz->questions()->count()
                * (self::CORRECT_ANSWER_BASE_SCORE + self::MAX_SPEED_BONUS);

            $xp = (new XpService())->award(
                $userId,
                'quiz',
                $locked->id,
                XpService::fromScore('quiz', $totalScore, $maxScore)
            );

            return [
                'score' => $totalScore,
                'xp_awarded' => (int) ($xp['awarded'] ?? 0),
                'xp' => $xp['xp'] ?? null,
                'correct_answers' => $correct,
            ];
        });
    }
}

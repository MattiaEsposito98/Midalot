<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MidalarioFocusEvent;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\MidalarioFinalizer;
use App\Services\MidalarioTimeline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MidalarioController extends Controller
{
    /**
     * Margine tra il clic su "Avvia" e l'inizio effettivo della prima domanda.
     * I giocatori interrogano il server ogni 2 secondi: con un margine di soli
     * 5 secondi il primo sondaggio utile puo' arrivare quando ne restano gia'
     * 3, mostrando un conto alla rovescia incompleto. 7 secondi garantiscono a
     * tutti di vedere l'intero "5, 4, 3, 2, 1" anche nel caso peggiore.
     */
    public const SECONDI_DI_ATTESA_PRIMA_DEL_VIA = 7;

    public function index()
    {
        $quizzes = Quiz::where('type', 'midalario')
            ->withCount(['questions', 'participants'])
            ->latest()
            ->get();

        return view('admin.midalario.index', compact('quizzes'));
    }

    public function create()
    {
        return view('admin.midalario.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validateMidalario($request);

        $data = [
            ...$validated,
            'type' => 'midalario',
            'created_by' => Auth::id(),
            'midalario_status' => 'open',
            'leaderboard_visible' => true,
        ];

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('covers', 'public');
        }

        $quiz = Quiz::create($data);

        return redirect()
            ->route('admin.midalario.index')
            ->with('success', 'Quiz Midalario creato.')
            ->with('announce_quiz', $this->shouldOfferAnnouncement($quiz) ? $quiz->id : null);
    }

    public function edit(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        return view('admin.midalario.edit', compact('quiz'));
    }

    public function update(Request $request, Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        $data = $this->validateMidalario($request);

        if ($request->has('remove_image') && $quiz->image_path) {
            Storage::disk('public')->delete($quiz->image_path);
            $data['image_path'] = null;
        }

        if ($request->hasFile('image')) {
            if ($quiz->image_path) {
                Storage::disk('public')->delete($quiz->image_path);
            }

            $data['image_path'] = $request->file('image')->store('covers', 'public');
        }

        $wasActive = (bool) $quiz->is_active;
        $quiz->update($data);

        // Il popup per l'annuncio compare quando il Midalario diventa attivo (o e' attivo e mai annunciato).
        $offer = $this->shouldOfferAnnouncement($quiz) && (! $wasActive || ! $quiz->announcements()->exists());

        return redirect()
            ->route('admin.midalario.index')
            ->with('success', 'Quiz Midalario aggiornato.')
            ->with('announce_quiz', $offer ? $quiz->id : null);
    }

    public function destroy(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        if ($quiz->image_path) {
            Storage::disk('public')->delete($quiz->image_path);
        }

        $quiz->delete();

        return redirect()
            ->route('admin.midalario.index')
            ->with('success', 'Quiz Midalario eliminato.');
    }

    public function closeParticipation(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        if ($quiz->midalario_status !== 'open') {
            return back()->with('error', 'Le iscrizioni non sono aperte.');
        }

        $quiz->update(['midalario_status' => 'closed']);

        return back()->with('success', 'Iscrizioni chiuse. Puoi avviare il quiz quando vuoi.');
    }

    public function reopenParticipation(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        if ($quiz->midalario_status !== 'closed') {
            return back()->with('error', 'Le iscrizioni non sono chiuse.');
        }

        $quiz->update(['midalario_status' => 'open']);

        return back()->with('success', 'Iscrizioni riaperte.');
    }

    public function start(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        if ($quiz->midalario_status !== 'closed') {
            return back()->with('error', 'Devi prima chiudere le iscrizioni.');
        }

        if ($quiz->questions()->count() === 0) {
            return back()->with('error', 'Aggiungi almeno una domanda prima di avviare il quiz.');
        }

        // Il cronometro parte qualche secondo nel futuro: quel margine serve al
        // "3, 2, 1" nella pagina dei giocatori. Senza, il conto alla rovescia
        // mangerebbe i primi secondi della prima domanda.
        $startedAt = now()->addSeconds(self::SECONDI_DI_ATTESA_PRIMA_DEL_VIA);
        $questionIds = $quiz->questions()->orderBy('id')->pluck('id')->all();

        foreach ($quiz->participants as $participant) {
            $shuffledQuestionIds = $questionIds;
            shuffle($shuffledQuestionIds);

            QuizAttempt::firstOrCreate(
                ['quiz_id' => $quiz->id, 'user_id' => $participant->user_id],
                [
                    'started_at' => $startedAt,
                    'completed' => false,
                    'score' => 0,
                    'question_order' => $shuffledQuestionIds,
                ]
            );
        }

        $quiz->update([
            'midalario_status' => 'running',
            'midalario_started_at' => $startedAt,
        ]);

        return back()->with('success', 'Quiz avviato per tutti i partecipanti in sala.');
    }

    public function monitor(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        (new MidalarioFinalizer())->finalizeIfNeeded($quiz);
        $quiz->refresh();

        $timeline = new MidalarioTimeline($quiz);
        $totalQuestions = $timeline->questions()->count();

        $window = $quiz->midalario_status === 'running' ? $timeline->currentWindow() : null;

        // Uscite dalla pagina durante le domande (cambio app, altra scheda...).
        $leavesByUser = MidalarioFocusEvent::where('quiz_id', $quiz->id)->get()->groupBy('user_id')
            ->map(fn ($events) => MidalarioFocusEvent::pairLeaves($events)->whereNotNull('question_index'));

        $participants = $quiz->participants()
            ->with(['user:id,nickname,email', 'user.latestMonthlyBadge'])
            ->get()
            ->map(function ($participant) use ($quiz, $window, $leavesByUser) {
                $attempt = QuizAttempt::where('quiz_id', $quiz->id)
                    ->where('user_id', $participant->user_id)
                    ->first();

                $answeredCount = $attempt
                    ? QuizAnswer::where('attempt_id', $attempt->id)->count()
                    : 0;

                // Allo scadere del tempo, MidalarioFinalizer riempie ogni domanda
                // non risposta con una riga "timeout": a quiz finito TUTTI hanno
                // answered_count pieno, anche chi non ha mai toccato il telefono.
                // Solo una risposta non-timeout e' prova che il dispositivo ha
                // davvero interagito.
                $realAnsweredCount = $attempt
                    ? QuizAnswer::where('attempt_id', $attempt->id)->where('is_timeout', false)->count()
                    : 0;

                $hasAnsweredCurrent = false;

                if ($attempt && $window) {
                    $questionId = $attempt->question_order[$window['index']] ?? $window['question']->id;

                    $hasAnsweredCurrent = QuizAnswer::where('attempt_id', $attempt->id)
                        ->where('question_id', $questionId)
                        ->exists();
                }

                return [
                    'user_id' => $participant->user_id,
                    'nickname' => $participant->user->nickname ?? $participant->user->email ?? 'Utente',
                    'badge' => $participant->user->latestMonthlyBadge?->label,
                    'joined_at' => $participant->created_at,
                    'ip_address' => $participant->ip_address,
                    'room_entered_at' => $participant->room_entered_at,
                    'answered_count' => $answeredCount,
                    'real_answered_count' => $realAnsweredCount,
                    'has_answered_current' => $hasAnsweredCurrent,
                    'completed' => (bool) ($attempt?->completed ?? false),
                    'score' => $attempt?->completed ? $attempt->score : null,
                    'leaves' => $leavesByUser->get($participant->user_id, collect())->count(),
                    'away_ms' => (int) $leavesByUser->get($participant->user_id, collect())->sum('away_ms'),
                    'leave_questions' => $leavesByUser->get($participant->user_id, collect())->pluck('question_index')->unique()->sort()->map(fn ($i) => $i + 1)->implode(', '),
                ];
            });

        return view('admin.midalario.monitor', [
            'quiz' => $quiz,
            'participants' => $participants,
            'totalQuestions' => $totalQuestions,
            'currentQuestionIndex' => $window['index'] ?? null,
        ]);
    }

    /**
     * Riepilogo per domanda: per ognuna, come hanno risposto tutti i
     * partecipanti (risposta data, esito, tempo, punti) e quante volte e'
     * stata scelta ciascuna risposta. Sola lettura.
     */
    public function questionsSummary(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        $questions = $quiz->questions()
            ->orderBy('id')
            ->with('answers:id,question_id,answer_text,is_correct')
            ->get(['id', 'quiz_id', 'question_text', 'image_path', 'audio_path', 'itunes_preview_url', 'video_path', 'time_limit_seconds']);

        $attempts = QuizAttempt::where('quiz_id', $quiz->id)->with('user:id,nickname,email')->get();
        $answersByQuestion = QuizAnswer::whereIn('attempt_id', $attempts->pluck('id'))->get()->groupBy('question_id');

        $summary = $questions->map(function ($question) use ($attempts, $answersByQuestion) {
            $given = ($answersByQuestion->get($question->id) ?? collect())->keyBy('attempt_id');
            $answerTexts = $question->answers->keyBy('id');

            $rows = $attempts->map(function (QuizAttempt $attempt) use ($given, $answerTexts) {
                $row = $given->get($attempt->id);
                $outcome = ! $row ? 'none' : ($row->is_correct ? 'correct' : ($row->is_timeout ? 'timeout' : 'wrong'));

                return [
                    'nickname' => $attempt->user?->nickname ?? $attempt->user?->email ?? 'utente eliminato',
                    'user_id' => $attempt->user_id,
                    'answer_text' => $row?->answer_id ? $answerTexts->get($row->answer_id)?->answer_text : null,
                    'outcome' => $outcome,
                    'time_taken' => $row?->time_taken,
                    'score' => $row?->score,
                ];
            })->sortBy(fn ($r) => [
                ['correct' => 0, 'wrong' => 1, 'timeout' => 2, 'none' => 3][$r['outcome']],
                $r['time_taken'] ?? PHP_INT_MAX,
            ])->values();

            $answered = $rows->whereIn('outcome', ['correct', 'wrong']);

            return [
                'question' => $question,
                'correct_answer' => $question->answers->firstWhere('is_correct', true),
                'choices' => $question->answers->sortBy('id')->map(fn ($a) => [
                    'text' => $a->answer_text,
                    'is_correct' => (bool) $a->is_correct,
                    'count' => $given->where('answer_id', $a->id)->count(),
                ])->values(),
                'rows' => $rows,
                'correct' => $rows->where('outcome', 'correct')->count(),
                'wrong' => $rows->where('outcome', 'wrong')->count(),
                'timeout' => $rows->where('outcome', 'timeout')->count(),
                'none' => $rows->where('outcome', 'none')->count(),
                'avg_time' => $answered->whereNotNull('time_taken')->avg('time_taken'),
            ];
        });

        return view('admin.midalario.questions-summary', [
            'quiz' => $quiz,
            'summary' => $summary,
            'attemptsCount' => $attempts->count(),
        ]);
    }

    public function participantAnswers(Quiz $quiz, User $user)
    {
        $this->ensureMidalario($quiz);

        $attempt = QuizAttempt::where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->first();

        $quiz->load([
            'questions' => function ($q) {
                $q->orderBy('id')->select(
                    'id', 'quiz_id', 'question_text',
                    'image_path', 'audio_path', 'audio_source', 'itunes_preview_url', 'video_path',
                );
            },
            'questions.answers:id,question_id,answer_text,is_correct',
        ]);

        $givenAnswers = $attempt
            ? QuizAnswer::where('attempt_id', $attempt->id)->get()->keyBy('question_id')
            : collect();

        $orderedQuestions = $quiz->questions;

        if ($attempt && ! empty($attempt->question_order)) {
            $questionsById = $quiz->questions->keyBy('id');

            $orderedQuestions = collect($attempt->question_order)
                ->map(fn ($questionId) => $questionsById->get($questionId))
                ->filter()
                ->values();
        }

        // La finestra i mostra a questo giocatore la domanda in posizione i del
        // suo ordine: le uscite si agganciano alla riga con lo stesso indice.
        $leaves = MidalarioFocusEvent::pairLeaves(
            MidalarioFocusEvent::where('quiz_id', $quiz->id)->where('user_id', $user->id)->get()
        );
        $leavesByIndex = $leaves->whereNotNull('question_index')->groupBy('question_index');

        $rows = $orderedQuestions->values()->map(function ($question, $index) use ($givenAnswers, $leavesByIndex) {
            $given = $givenAnswers->get($question->id);
            $correctAnswer = $question->answers->firstWhere('is_correct', true);
            $givenAnswer = $given?->answer_id
                ? $question->answers->firstWhere('id', $given->answer_id)
                : null;

            return [
                'question_text' => $question->question_text,
                'given_answer_text' => $givenAnswer?->answer_text,
                'correct_answer_text' => $correctAnswer?->answer_text,
                'is_correct' => (bool) ($given?->is_correct ?? false),
                'is_wrong' => (bool) ($given?->is_wrong ?? false),
                'is_timeout' => (bool) ($given?->is_timeout ?? ! $given),
                'time_taken' => $given?->time_taken,
                'score' => $given?->score ?? 0,
                'leaves' => $leavesByIndex->get($index, collect())->values(),
            ];
        });

        return view('admin.midalario.participant-answers', [
            'quiz' => $quiz,
            'user' => $user,
            'attempt' => $attempt,
            'rows' => $rows,
            'leaves' => $leaves,
        ]);
    }

    public function pdfData(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        $questions = $quiz->questions()
            ->orderBy('id')
            ->with('answers:id,question_id,answer_text')
            ->get()
            ->map(function ($question) {
                $hasAudio = (bool) ($question->audio_path || $question->itunes_preview_url);

                return [
                    'question_text' => $question->question_text,
                    'has_image' => (bool) $question->image_path,
                    'image_url' => $question->image_path ? asset('storage/'.$question->image_path) : null,
                    'has_audio' => $hasAudio,
                    'has_video' => (bool) $question->video_path,
                    'answers' => $question->answers->pluck('answer_text')->values(),
                ];
            });

        return response()->json([
            'title' => $quiz->title,
            'questions' => $questions,
        ]);
    }

    private function validateMidalario(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
            'midalario_scheduled_at' => ['required', 'date'],
            'midalario_prize' => ['nullable', 'string', 'max:150'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);
    }

    /** Ha senso proporre l'email di annuncio: attivo, iscrizioni aperte, orario futuro, mai annunciato. */
    private function shouldOfferAnnouncement(Quiz $quiz): bool
    {
        return $quiz->is_active
            && $quiz->midalario_status === 'open'
            && $quiz->midalario_scheduled_at?->isFuture()
            && ! $quiz->announcements()->exists();
    }

    private function ensureMidalario(Quiz $quiz): void
    {
        abort_unless($quiz->type === 'midalario', 404);
    }
}

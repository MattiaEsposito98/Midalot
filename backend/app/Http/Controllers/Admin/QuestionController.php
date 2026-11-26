<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class QuestionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(string $quiz)
    {
        $quiz = Quiz::findOrFail($quiz);

        // Qui l'admin vede anche le bozze AI (nel gioco sono nascoste).
        $questions = $quiz->questions()
            ->withoutGlobalScope('approved')
            ->with('answers')
            ->orderByRaw("review_status = 'pending' desc")
            ->orderBy('id')
            ->get();

        return view('admin.questions.index', compact('quiz', 'questions'));
    }

    /**
     * Rende disponibile (in gioco) una bozza AI.
     */
    public function approve(string $quiz, string $question)
    {
        $question = Question::withoutGlobalScope('approved')
            ->where('quiz_id', $quiz)
            ->findOrFail($question);

        $question->update(['review_status' => Question::STATUS_APPROVED]);

        return back()->with('success', 'Domanda attivata: ora e\' disponibile.');
    }

    /**
     * Rende disponibili tutte le bozze AI di un quiz.
     */
    public function approveAll(string $quiz)
    {
        $quiz = Quiz::findOrFail($quiz);

        $count = Question::withoutGlobalScope('approved')
            ->where('quiz_id', $quiz->id)
            ->where('review_status', Question::STATUS_PENDING)
            ->update(['review_status' => Question::STATUS_APPROVED]);

        return back()->with('success', "Attivate {$count} domande.");
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(string $quiz)
    {
        $quiz = Quiz::findOrFail($quiz);

        return view('admin.questions.create', compact('quiz'));
    }
    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, string $quiz)
    {
        $quiz = Quiz::findOrFail($quiz);
        $isTraining = $quiz->type === 'training';

        if ($isTraining) {
            $request->merge([
                'answers' => collect($request->input('answers', []))
                    ->map(fn ($answer) => trim((string) $answer))
                    ->filter(fn ($answer) => $answer !== '')
                    ->values()
                    ->all(),
            ]);
        }

        $answersCount = count($request->input('answers', []));

        $request->validate([
            'question_text' => 'required|string',
            'time_limit_seconds' => 'required|integer|min:5',
            'answers' => $isTraining ? 'required|array|min:2|max:4' : 'required|array|size:4',
            'answers.*' => 'required|string|max:255',
            'correct_answer' => 'required|integer|min:0|max:'.max(0, $answersCount - 1),

            'image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'audio_source' => 'nullable|in:upload,itunes',
            'audio' => 'nullable|mimes:mp3,wav,ogg|max:5120',
            'itunes_track_id' => 'required_if:audio_source,itunes|nullable|integer',
            'itunes_track_name' => 'required_if:audio_source,itunes|nullable|string|max:255',
            'itunes_artist_name' => 'required_if:audio_source,itunes|nullable|string|max:255',
            'itunes_preview_url' => 'required_if:audio_source,itunes|nullable|url|max:500',
            'audio_start_seconds' => 'nullable|numeric|min:0|max:3600',
            'audio_end_seconds' => 'nullable|numeric|min:0|max:3600|gt:audio_start_seconds',
            'video' => 'nullable|mimes:mp4,mov,webm|max:20000',
        ], [
            'audio_end_seconds.gt' => 'Il secondo finale dell\'audio deve essere maggiore di quello iniziale.',
        ]);

        $data = [
            'quiz_id' => $quiz->id,
            'question_text' => $request->question_text,
            'time_limit_seconds' => $request->time_limit_seconds,
        ];

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('questions', 'public');
        }

        if ($request->input('audio_source') === 'itunes') {
            $data['audio_source'] = 'itunes';
            $data['itunes_track_id'] = $request->itunes_track_id;
            $data['itunes_track_name'] = $request->itunes_track_name;
            $data['itunes_artist_name'] = $request->itunes_artist_name;
            $data['itunes_preview_url'] = $request->itunes_preview_url;
            $data['audio_start_seconds'] = $request->filled('audio_start_seconds') ? $request->audio_start_seconds : null;
            $data['audio_end_seconds'] = $request->filled('audio_end_seconds') ? $request->audio_end_seconds : null;
        } elseif ($request->hasFile('audio')) {
            $data['audio_source'] = 'upload';
            $data['audio_path'] = $request->file('audio')->store('questions', 'public');
            $data['audio_start_seconds'] = null;
            $data['audio_end_seconds'] = null;
        }

        if ($request->hasFile('video')) {
            $data['video_path'] = $request->file('video')->store('questions', 'public');
        }

        $question = Question::create($data);

        // 🔥 SALVATAGGIO RISPOSTE
        foreach ($request->answers as $index => $answerText) {

            Answer::create([
                'question_id' => $question->id,
                'answer_text' => $answerText,
                'is_correct' => $request->correct_answer == $index,
            ]);
        }

        return redirect()
            ->route('admin.quizzes.questions.index', $quiz->id)
            ->with('success', 'Domanda creata con successo!');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $quiz, string $question)
    {
        $quiz = Quiz::findOrFail($quiz);

        $question = Question::withoutGlobalScope('approved')
            ->where('quiz_id', $quiz->id)
            ->findOrFail($question);

        return view('admin.questions.edit', compact('quiz', 'question'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $quiz, string $question)
    {
        $quiz = Quiz::findOrFail($quiz);
        $isTraining = $quiz->type === 'training';

        $question = Question::withoutGlobalScope('approved')
            ->where('quiz_id', $quiz->id)
            ->findOrFail($question);

        if ($isTraining) {
            $request->merge([
                'answers' => collect($request->input('answers', []))
                    ->map(fn ($answer) => trim((string) $answer))
                    ->filter(fn ($answer) => $answer !== '')
                    ->values()
                    ->all(),
            ]);
        }

        $answersCount = count($request->input('answers', []));

        $request->validate([
            'question_text' => 'required|string',
            'time_limit_seconds' => 'required|integer|min:5',
            'answers' => $isTraining ? 'required|array|min:2|max:4' : 'required|array|size:4',
            'answers.*' => 'required|string|max:255',
            'correct_answer' => 'required|integer|min:0|max:'.max(0, $answersCount - 1),

            'image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'audio_source' => 'nullable|in:upload,itunes',
            'audio' => 'nullable|mimes:mp3,wav,ogg|max:5120',
            'itunes_track_id' => 'required_if:audio_source,itunes|nullable|integer',
            'itunes_track_name' => 'required_if:audio_source,itunes|nullable|string|max:255',
            'itunes_artist_name' => 'required_if:audio_source,itunes|nullable|string|max:255',
            'itunes_preview_url' => 'required_if:audio_source,itunes|nullable|url|max:500',
            'audio_start_seconds' => 'nullable|numeric|min:0|max:3600',
            'audio_end_seconds' => 'nullable|numeric|min:0|max:3600|gt:audio_start_seconds',
            'video' => 'nullable|mimes:mp4,mov,webm|max:20000',
        ], [
            'audio_end_seconds.gt' => 'Il secondo finale dell\'audio deve essere maggiore di quello iniziale.',
        ]);

        $data = [
            'question_text' => $request->question_text,
            'time_limit_seconds' => $request->time_limit_seconds,
        ];

        // =====================
        // IMAGE
        // =====================
        if ($request->has('remove_image') && $question->image_path) {
            Storage::disk('public')->delete($question->image_path);
            $data['image_path'] = null;
        }

        if ($request->hasFile('image')) {
            if ($question->image_path) {
                Storage::disk('public')->delete($question->image_path);
            }

            $data['image_path'] = $request->file('image')
                ->store('questions', 'public');
        }

        // =====================
        // AUDIO
        // =====================
        if ($request->input('audio_source') === 'itunes') {
            if ($question->audio_path) {
                Storage::disk('public')->delete($question->audio_path);
            }

            $data['audio_path'] = null;
            $data['audio_source'] = 'itunes';
            $data['itunes_track_id'] = $request->itunes_track_id;
            $data['itunes_track_name'] = $request->itunes_track_name;
            $data['itunes_artist_name'] = $request->itunes_artist_name;
            $data['itunes_preview_url'] = $request->itunes_preview_url;
            $data['audio_start_seconds'] = $request->filled('audio_start_seconds') ? $request->audio_start_seconds : null;
            $data['audio_end_seconds'] = $request->filled('audio_end_seconds') ? $request->audio_end_seconds : null;
        } else {
            $data['audio_source'] = 'upload';
            $data['itunes_track_id'] = null;
            $data['itunes_track_name'] = null;
            $data['itunes_artist_name'] = null;
            $data['itunes_preview_url'] = null;
            $data['audio_start_seconds'] = null;
            $data['audio_end_seconds'] = null;

            if ($request->has('remove_audio') && $question->audio_path) {
                Storage::disk('public')->delete($question->audio_path);
                $data['audio_path'] = null;
            }

            if ($request->hasFile('audio')) {
                if ($question->audio_path) {
                    Storage::disk('public')->delete($question->audio_path);
                }

                $data['audio_path'] = $request->file('audio')
                    ->store('questions', 'public');
            }
        }

        // =====================
        // VIDEO
        // =====================
        if ($request->has('remove_video') && $question->video_path) {
            Storage::disk('public')->delete($question->video_path);
            $data['video_path'] = null;
        }

        if ($request->hasFile('video')) {
            if ($question->video_path) {
                Storage::disk('public')->delete($question->video_path);
            }

            $data['video_path'] = $request->file('video')
                ->store('questions', 'public');
        }

        $question->update($data);

        // Le risposte si aggiornano al loro posto (stesso ordine del form, per
        // id). Prima venivano cancellate e ricreate: la cancellazione si
        // portava dietro in cascata le risposte gia' date dai giocatori
        // (quiz_answers). Il 26/11/2026 la correzione di un refuso a Midalario
        // finito ha cancellato la domanda 1 di 13 giocatori dal riepilogo.
        $existing = $question->answers()->orderBy('id')->get()->values();
        $texts = array_values($request->answers);

        foreach ($texts as $index => $answerText) {
            $values = [
                'answer_text' => $answerText,
                'is_correct' => $request->correct_answer == $index,
            ];

            if (isset($existing[$index])) {
                $existing[$index]->update($values);
            } else {
                Answer::create(['question_id' => $question->id, ...$values]);
            }
        }

        // Solo se il numero di risposte e' diminuito (Training: da 2 a 4).
        $existing->slice(count($texts))->each->delete();

        return redirect()
            ->route('admin.quizzes.questions.index', $quiz->id)
            ->with('success', 'Domanda aggiornata!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $quiz, string $question)
    {
        $quiz = Quiz::findOrFail($quiz);

        $question = Question::withoutGlobalScope('approved')
            ->where('quiz_id', $quiz->id)
            ->findOrFail($question);

        // Cancella file collegati
        if ($question->image_path) {
            Storage::disk('public')->delete($question->image_path);
        }

        if ($question->audio_path) {
            Storage::disk('public')->delete($question->audio_path);
        }

        if ($question->video_path) {
            Storage::disk('public')->delete($question->video_path);
        }

        $question->delete();

        return back()->with('success', 'Domanda eliminata!');
    }
}

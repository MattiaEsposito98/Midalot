<?php

namespace App\Console\Commands;

use App\Models\Question;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Ricava il Training di origine delle domande gia' copiate nei One Shot (e nei
 * Midalario) prima che "Pesca dai Training" lo salvasse: confronta testo e
 * risposte con le domande dei Training. Se il risultato non e' unico la
 * domanda resta senza origine (niente etichetta, nessun errore).
 */
class BackfillQuestionOrigins extends Command
{
    protected $signature = 'app:backfill-question-origins {--dry-run : Mostra cosa farebbe senza scrivere}';

    protected $description = 'Collega le domande copiate dai Training al Training di origine';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        // Domande dei Training, indicizzate per testo normalizzato.
        $byText = [];
        foreach (Question::withoutGlobalScope('approved')
            ->whereHas('quiz', fn ($q) => $q->where('type', 'training'))
            ->with('answers:id,question_id,answer_text')
            ->get(['id', 'quiz_id', 'question_text']) as $t) {
            $byText[$this->norm($t->question_text)][] = $t;
        }

        $targets = Question::withoutGlobalScope('approved')
            ->whereNull('origin_quiz_id')
            ->whereHas('quiz', fn ($q) => $q->whereIn('type', ['assigned', 'midalario']))
            ->with('answers:id,question_id,answer_text')
            ->get(['id', 'quiz_id', 'question_text']);

        $found = 0;
        $ambiguous = 0;
        $missing = 0;

        foreach ($targets as $q) {
            $candidates = collect($byText[$this->norm($q->question_text)] ?? []);
            $quizIds = $candidates->pluck('quiz_id')->unique();

            // Piu' Training con lo stesso testo: decide l'insieme delle risposte.
            if ($quizIds->count() > 1) {
                $answers = $this->answerKey($q);
                $quizIds = $candidates->filter(fn ($c) => $this->answerKey($c) === $answers)->pluck('quiz_id')->unique();
            }

            if ($quizIds->count() === 1) {
                $found++;
                if (! $dry) {
                    Question::withoutGlobalScope('approved')->whereKey($q->id)->update(['origin_quiz_id' => $quizIds->first()]);
                }
            } elseif ($candidates->isEmpty()) {
                $missing++;
            } else {
                $ambiguous++;
            }
        }

        $this->info(($dry ? 'DRY-RUN: nessuna scrittura. ' : '')."Domande esaminate: {$targets->count()} | origine trovata: {$found} | piu' Training possibili: {$ambiguous} | nessun Training uguale: {$missing}");

        return self::SUCCESS;
    }

    private function norm(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::of($text)->ascii()->lower()->toString()));
    }

    private function answerKey(Question $q): string
    {
        $answers = $q->answers->map(fn ($a) => $this->norm($a->answer_text))->sort()->values()->all();

        return implode('|', $answers);
    }
}

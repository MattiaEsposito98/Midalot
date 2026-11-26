<?php

namespace App\Services;

use App\Models\Quiz;
use Illuminate\Support\Collection;

class MidalarioTimeline
{
    /**
     * Margine dopo la fine di una finestra in cui la risposta alla domanda
     * appena scaduta viene ancora accettata. Copre la latenza di rete: il
     * giocatore clicca quando a schermo manca ancora un attimo, ma la
     * richiesta arriva al server qualche centinaio di millisecondi dopo.
     * Il tempo impiegato resta comunque limitato alla durata della domanda.
     */
    public const LATE_GRACE_MS = 1500;

    private ?Collection $questions = null;

    public function __construct(private Quiz $quiz)
    {
    }

    public function questions(): Collection
    {
        if ($this->questions === null) {
            $this->questions = $this->quiz->questions()->orderBy('id')->get();
        }

        return $this->questions;
    }

    public function totalSeconds(): int
    {
        return (int) $this->questions()->sum('time_limit_seconds');
    }

    /**
     * Returns the currently active question window (index, question, starts_at, ends_at),
     * or null if the quiz hasn't started yet or every question's time has already elapsed.
     */
    public function currentWindow(): ?array
    {
        if (! $this->quiz->midalario_started_at) {
            return null;
        }

        $cursor = $this->quiz->midalario_started_at->copy();
        $now = now();

        foreach ($this->questions() as $index => $question) {
            $endsAt = $cursor->copy()->addSeconds((int) $question->time_limit_seconds);

            if ($now->lt($endsAt)) {
                return [
                    'index' => $index,
                    'question' => $question,
                    'starts_at' => $cursor,
                    'ends_at' => $endsAt,
                ];
            }

            $cursor = $endsAt;
        }

        return null;
    }

    /**
     * Finestra appena scaduta (da meno di LATE_GRACE_MS), oppure null.
     */
    public function recentlyEndedWindow(): ?array
    {
        if (! $this->quiz->midalario_started_at) {
            return null;
        }

        $cursor = $this->quiz->midalario_started_at->copy();
        $now = now();

        foreach ($this->questions() as $index => $question) {
            $endsAt = $cursor->copy()->addSeconds((int) $question->time_limit_seconds);

            if ($now->lt($endsAt)) {
                return null;
            }

            if ($now->lt($endsAt->copy()->addMilliseconds(self::LATE_GRACE_MS))) {
                return [
                    'index' => $index,
                    'question' => $question,
                    'starts_at' => $cursor,
                    'ends_at' => $endsAt,
                ];
            }

            $cursor = $endsAt;
        }

        return null;
    }

    public function isFinished(): bool
    {
        return $this->quiz->midalario_started_at !== null && $this->currentWindow() === null;
    }

    /**
     * Finita e trascorso anche il margine per le risposte in ritardo: solo
     * da qui la partita si puo' chiudere senza scartare l'ultima risposta.
     */
    public function isClosedForAnswers(): bool
    {
        return $this->isFinished() && $this->recentlyEndedWindow() === null;
    }
}

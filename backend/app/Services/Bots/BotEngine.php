<?php

namespace App\Services\Bots;

use App\Models\BotAction;
use App\Models\Challenge;
use App\Models\Minigioco;
use App\Models\Quiz;
use App\Models\User;
use App\Models\UserAvatar;
use App\Services\PeriodLeaderboardService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Cervello dei profili gestiti da Midalot. A ogni tick (ogni 10 minuti):
 * 1. agenda del giorno (giorno di pausa? bonus login a che ora? training?);
 * 2. scopre One Shot e minigiochi nuovi e decide se e quando giocarli (2-48 ore dopo);
 * 3. esegue le azioni arrivate all'orario, con la regola di taratura: prima di
 *    una partita che conta in classifica il bot controlla di essere sotto
 *    l'utente vero nella sua posizione limite del mese (cap_rank), altrimenti
 *    rimanda. I punti salgono solo giocando: nessun punteggio inventato.
 */
class BotEngine
{
    /** @var array<string, mixed> cache dei calcoli di classifica per tick */
    private array $memo = [];

    public function __construct(
        private PeriodLeaderboardService $leaderboard,
        private BotDice $dice,
        private BotPlayer $player,
        private BotMinigiocoPlayer $minigiochi,
        private BotWardrobe $wardrobe,
    ) {
    }

    /** @return array<int, string> righe di riepilogo */
    public function tick(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $this->memo = [];
        $log = [];

        $bots = User::where('is_bot', true)->whereNotNull('bot_profile')->get();

        foreach ($bots as $bot) {
            $this->resolvePortrait($bot, $now);

            // In pausa dalla pagina admin: niente agenda e niente partite.
            if ($bot->bot_paused_at) {
                continue;
            }

            $this->planDay($bot, $now);
            $this->discoverOneShots($bot, $now);
            $this->discoverMinigiochi($bot, $now);
            $this->discoverChallenges($bot, $now);
            $log = array_merge($log, $this->runDue($bot, $now));
        }

        return $log;
    }

    private function planDay(User $bot, Carbon $now): void
    {
        $day = (int) $now->format('Ymd');

        if (BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_DAY)->where('target_id', $day)->exists()) {
            return;
        }

        $profile = BotPlayer::profile($bot);
        $off = $this->dice->chance($profile['off_day_prob']);

        $this->record($bot, BotAction::KIND_DAY, $day, $now->copy()->startOfDay(), 'done', $off ? 'off' : 'on');

        if ($off) {
            return;
        }

        if ($this->dice->chance($profile['login_prob'])) {
            $this->record($bot, BotAction::KIND_LOGIN, $day, $this->timeToday($now));
        }

        if ($this->dice->chance($profile['training_prob'])) {
            [$min, $max] = $profile['training_sessions'];
            for ($i = $this->dice->int($min, $max); $i > 0; $i--) {
                $this->record($bot, BotAction::KIND_TRAINING, null, $this->timeToday($now));
            }
        }

        // Prima volta: si fa l'avatar (aspetto scelto a caso, o il genere dato alla creazione).
        if (! UserAvatar::where('user_id', $bot->id)->exists()
            && ! BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_AVATAR)->whereIn('status', ['pending', 'done'])->exists()) {
            $this->record($bot, BotAction::KIND_AVATAR, null, $this->timeToday($now));
        }

        // Negozio: in media shop_per_week visite a settimana.
        if ($this->dice->chance((float) ($profile['shop_per_week'] ?? 0) / 7)) {
            $this->record($bot, BotAction::KIND_SHOP, $day, $this->timeToday($now));
        }
    }

    /** Il bot ha cambiato aspetto: serve un ritratto nuovo (lo fa un browser, app:bots-portrait). */
    private function needPortrait(User $bot, Carbon $at): void
    {
        $note = (string) ($bot->fresh()->avatar_url ?? '');
        $waiting = BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_PORTRAIT)->where('status', 'waiting')->first();

        $waiting
            ? $waiting->update(['scheduled_at' => $at])
            : BotAction::create(['user_id' => $bot->id, 'kind' => BotAction::KIND_PORTRAIT, 'scheduled_at' => $at, 'status' => 'waiting', 'note' => $note]);
    }

    /** Ritratto in attesa: fatto quando avatar_url e' cambiato rispetto a quando serviva. */
    private function resolvePortrait(User $bot, Carbon $now): void
    {
        $current = (string) ($bot->avatar_url ?? '');

        BotAction::where('user_id', $bot->id)
            ->where('kind', BotAction::KIND_PORTRAIT)
            ->where('status', 'waiting')
            ->where('note', '!=', $current)
            ->update(['status' => 'done', 'done_at' => $now]);
    }

    /** One Shot giocabili che il bot non ha ancora in agenda. */
    private function discoverOneShots(User $bot, Carbon $now): void
    {
        $known = BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_ONESHOT)->pluck('target_id')->all();

        $quizzes = Quiz::where('type', 'assigned')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('disponibile_fino_a')->orWhere('disponibile_fino_a', '>', $now))
            ->where(fn ($q) => $q->where('restrict_to_specific_users', false)
                ->orWhereHas('users', fn ($u) => $u->where('users.id', $bot->id)))
            ->whereHas('questions')
            ->whereDoesntHave('attempts', fn ($a) => $a->where('user_id', $bot->id))
            ->whereNotIn('id', $known)
            ->get();

        $this->planGames($bot, BotAction::KIND_ONESHOT, $quizzes, $now);
    }

    /** Minigiochi giocabili (dei tipi che il bot sa giocare) non ancora in agenda. */
    private function discoverMinigiochi(User $bot, Carbon $now): void
    {
        $known = BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_MINIGIOCO)->pluck('target_id')->all();

        $giochi = Minigioco::where('is_active', true)
            ->whereIn('tipo', BotMinigiocoPlayer::TIPI)
            ->where(fn ($q) => $q->whereNull('disponibile_fino_a')->orWhere('disponibile_fino_a', '>', $now))
            ->whereHas('rounds')
            ->whereDoesntHave('attempts', fn ($a) => $a->where('user_id', $bot->id))
            ->whereNotIn('id', $known)
            ->get();

        $this->planGames($bot, BotAction::KIND_MINIGIOCO, $giochi, $now);
    }

    /**
     * Sfide ricevute non ancora in agenda: a volte il bot rifiuta, altrimenti
     * gioca tra 2 e 30 ore dopo. Le live non le accetta: dopo 10 minuti
     * diventano differite da sole e il bot le gioca come le altre.
     */
    private function discoverChallenges(User $bot, Carbon $now): void
    {
        $known = BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_CHALLENGE)->pluck('target_id')->all();

        $challenges = Challenge::where('status', 'open')
            ->whereNull('live_started_at')
            ->whereHas('participants', fn ($q) => $q->where('user_id', $bot->id)->whereIn('status', ['invited', 'accepted']))
            ->whereDoesntHave('attempts', fn ($q) => $q->where('user_id', $bot->id))
            ->whereNotIn('id', $known)
            ->get();

        [$min, $max] = config('bots.challenge_delay_hours');

        foreach ($challenges as $challenge) {
            // Una live non avviata scade fra 10 minuti ma poi diventa differita da 72 ore.
            $expires = $challenge->mode === 'live'
                ? $challenge->created_at->copy()->addMinutes(10)->addHours(72)
                : $challenge->expires_at;
            $latest = $expires->copy()->subHour();

            $when = $this->activeHourAfter($now->copy()->addMinutes($this->dice->int($min * 60, $max * 60)), $now->copy()->addHours($min));
            if ($when->gte($latest)) {
                $when = $latest->lte($now) ? null : $now->copy()->addSeconds($this->dice->int(60, max(60, (int) $now->diffInSeconds($latest))));
            }

            if (! $when) {
                $this->record($bot, BotAction::KIND_CHALLENGE, $challenge->id, $now, 'skipped', 'scade troppo presto');

                continue;
            }

            $decline = ! $challenge->isChallenger($bot->id) && $this->dice->chance((float) config('bots.challenge_decline_prob'));
            $this->record($bot, BotAction::KIND_CHALLENGE, $challenge->id, $when, 'pending', $decline ? 'rifiuta' : null);
        }
    }

    /** Decide se e quando giocare ogni gioco appena scoperto (One Shot o minigioco). */
    private function planGames(User $bot, string $kind, iterable $games, Carbon $now): void
    {
        $profile = BotPlayer::profile($bot);

        foreach ($games as $game) {
            if (! $this->dice->chance($profile['game_quota'])) {
                $this->record($bot, $kind, $game->id, $now, 'skipped', 'quota');

                continue;
            }

            $when = $this->scheduleGame($now, $game->disponibile_fino_a);
            $when
                ? $this->record($bot, $kind, $game->id, $when)
                : $this->record($bot, $kind, $game->id, $now, 'skipped', 'scade troppo presto');
        }
    }

    private function runDue(User $bot, Carbon $now): array
    {
        $log = [];
        $due = BotAction::where('user_id', $bot->id)
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', $now)
            ->orderBy('scheduled_at')
            ->limit((int) config('bots.max_actions_per_tick', 2))
            ->get();

        foreach ($due as $action) {
            try {
                $log[] = $bot->nickname.': '.$this->run($bot, $action, $now);
            } catch (Throwable $e) {
                $action->update(['status' => 'failed', 'done_at' => $now, 'note' => mb_substr($e->getMessage(), 0, 250)]);
                $log[] = "{$bot->nickname}: {$action->kind} fallito ({$e->getMessage()})";
            }
        }

        return $log;
    }

    private function run(User $bot, BotAction $action, Carbon $now): string
    {
        // L'azione si esegue all'orario previsto, ma mai nel futuro.
        $at = $action->scheduled_at->copy()->max($now->copy()->subMinutes(9))->min($now);

        switch ($action->kind) {
            case BotAction::KIND_LOGIN:
                $granted = $this->player->dailyBonus($bot, $at);
                $action->update(['status' => 'done', 'done_at' => $at, 'score' => $granted ? 1000 : 0]);

                return 'bonus giornaliero';

            case BotAction::KIND_TRAINING:
                $quiz = $this->pickTraining($bot);
                if (! $quiz) {
                    $action->update(['status' => 'skipped', 'done_at' => $at, 'note' => 'nessun training']);

                    return 'nessun training giocabile';
                }
                $res = $this->player->playTraining($bot, $quiz, $at);
                $action->update(['status' => 'done', 'done_at' => $at, 'target_id' => $quiz->id, 'score' => $res['score'], 'note' => "{$res['correct']}/{$res['total']}"]);

                return "training {$quiz->id} ({$res['correct']}/{$res['total']})";

            case BotAction::KIND_ONESHOT:
            case BotAction::KIND_MINIGIOCO:
                return $this->runGame($bot, $action, $at);

            case BotAction::KIND_CHALLENGE:
                return $this->runChallenge($bot, $action, $at);

            case BotAction::KIND_AVATAR:
                $gender = in_array($action->note, ['m', 'f'], true) ? $action->note : null;
                $this->wardrobe->saveLook($bot, $this->wardrobe->randomLook($gender), $at);
                $action->update(['status' => 'done', 'done_at' => $at]);
                $this->needPortrait($bot, $at);

                return 'avatar creato';

            case BotAction::KIND_SHOP:
                $what = $this->wardrobe->shop($bot, $at);
                $action->update(['status' => $what ? 'done' : 'skipped', 'done_at' => $at, 'note' => $what ?? 'niente da comprare']);
                if ($what) {
                    $this->needPortrait($bot, $at);
                }

                return 'negozio: '.($what ?? 'niente');
        }

        $action->update(['status' => 'skipped', 'done_at' => $at, 'note' => 'tipo sconosciuto']);

        return "azione {$action->kind} ignorata";
    }

    /** Sfida ricevuta: gioca o rifiuta (le sfide non contano nella classifica premi). */
    private function runChallenge(User $bot, BotAction $action, Carbon $at): string
    {
        $challenge = Challenge::find($action->target_id);

        if (! $challenge || $challenge->status !== 'open') {
            $action->update(['status' => 'skipped', 'done_at' => $at, 'note' => 'sfida chiusa']);

            return "sfida {$action->target_id} gia' chiusa";
        }

        if ($action->note === 'rifiuta') {
            $this->player->declineChallenge($bot, $challenge, $at);
            $action->update(['status' => 'done', 'done_at' => $at, 'note' => 'rifiutata']);

            return "sfida {$challenge->id} rifiutata";
        }

        if ($this->isOffDay($bot, $at) && $challenge->expires_at && $at->copy()->addDay()->lt($challenge->expires_at->copy()->subHour())) {
            $action->update(['scheduled_at' => $at->copy()->addDay(), 'note' => 'rimandato: giorno di pausa']);

            return "sfida {$challenge->id} rimandata (giorno di pausa)";
        }

        $res = $this->player->playChallenge($bot, $challenge, $at);
        $score = (int) $challenge->attempts()->where('user_id', $bot->id)->value('score');
        $action->update(['status' => 'done', 'done_at' => $at, 'score' => $score, 'note' => "{$res['correct']}/{$res['total']}, sfida {$res['status']}"]);

        return "sfida {$challenge->id}: {$res['correct']}/{$res['total']}";
    }

    /** Una partita che conta in classifica: One Shot o minigioco. */
    private function runGame(User $bot, BotAction $action, Carbon $at): string
    {
        $isQuiz = $action->kind === BotAction::KIND_ONESHOT;
        $label = $isQuiz ? 'One Shot' : 'Minigioco';
        $quiz = $isQuiz ? Quiz::find($action->target_id) : Minigioco::find($action->target_id);

        if (! $quiz || ! $quiz->isPlayable()) {
            $action->update(['status' => 'skipped', 'done_at' => $at, 'note' => 'non piu\' giocabile']);

            return "{$label} {$action->target_id} non piu' giocabile";
        }

        $reason = $this->isOffDay($bot, $at) ? 'giorno di pausa' : $this->blockedByLeaderboard($bot, $at);

        if ($reason) {
            [$min, $max] = config('bots.postpone_hours');
            $later = $this->activeHourAfter($at->copy()->addMinutes($this->dice->int($min * 60, $max * 60)), $at->copy()->addHours($min));

            if ($quiz->disponibile_fino_a && $later->gte($quiz->disponibile_fino_a->copy()->subMinutes(30))) {
                $action->update(['status' => 'skipped', 'done_at' => $at, 'note' => $reason]);

                return "{$label} {$quiz->id} saltato ({$reason})";
            }

            $action->update(['scheduled_at' => $later, 'note' => "rimandato: {$reason}"]);

            return "{$label} {$quiz->id} rimandato ({$reason})";
        }

        if ($isQuiz) {
            $res = $this->player->playOneShot($bot, $quiz, $at);
            $note = "{$res['correct']} giuste su {$res['answered']}";
        } else {
            $res = $this->minigiochi->play($bot, $quiz, $at);
            $note = "{$res['correct']} round giusti su {$res['rounds']}";
        }
        $action->update(['status' => 'done', 'done_at' => $at, 'score' => $res['score'], 'note' => $note]);

        return "{$label} {$quiz->id}: {$res['score']} ({$note})";
    }

    /**
     * Regola di taratura: null se il bot puo' giocare, altrimenti il motivo.
     * Il bot gioca solo se ha meno punti, nel mese, dell'utente vero in
     * posizione cap_rank (cap_rank_quiet se gli utenti attivi sono meno di 5).
     * Con meno utenti di cap_rank si usa il ritmo del mese scorso.
     */
    public function blockedByLeaderboard(User $bot, Carbon $at): ?string
    {
        $ceiling = $this->ceilingFor($bot, $at);

        if ($ceiling === null) {
            return null;
        }

        $mine = (int) ($this->leaderboard->pointsForUsers([$bot->id], $at->copy()->startOfMonth(), $at->copy()->endOfMonth())->get($bot->id) ?? 0);

        return $mine < $ceiling ? null : 'gia\' in fascia';
    }

    public function ceilingFor(User $bot, Carbon $at): ?int
    {
        $profile = BotPlayer::profile($bot);
        $humans = $this->humanScores($at->copy()->startOfMonth(), $at->copy()->endOfMonth());
        $active = $humans->filter(fn ($s) => $s >= (int) config('bots.active_min_score'))->count();
        $rank = $active >= 5 ? (int) $profile['cap_rank'] : (int) $profile['cap_rank_quiet'];

        if ($humans->count() >= $rank) {
            return (int) $humans[$rank - 1];
        }

        // Pochi utenti nel mese: ritmo del mese scorso alla stessa posizione.
        $last = $this->humanScores($at->copy()->subMonthNoOverflow()->startOfMonth(), $at->copy()->subMonthNoOverflow()->endOfMonth());
        if ($last->isEmpty()) {
            return null;
        }

        $reference = (int) ($last[$rank - 1] ?? $last->last());
        $elapsed = $at->copy()->startOfMonth()->diffInSeconds($at) / max(1, $at->copy()->startOfMonth()->diffInSeconds($at->copy()->endOfMonth()));

        return (int) round($reference * $elapsed);
    }

    /** @return Collection<int, int> punteggi degli utenti veri, dal piu' alto */
    private function humanScores(Carbon $start, Carbon $end): Collection
    {
        $key = 'h'.$start->format('Ym');

        return $this->memo[$key] ??= $this->leaderboard->aggregate($start, $end, humansOnly: true)
            ->pluck('total_score')
            ->map(fn ($s) => (int) $s)
            ->values();
    }

    private function pickTraining(User $bot): ?Quiz
    {
        $candidates = Quiz::where('type', 'training')
            ->where('is_active', true)
            ->whereHas('trainingCategory', fn ($q) => $q->where('is_active', true))
            ->withCount('questions')
            ->get()
            ->filter(fn (Quiz $q) => $q->questions_count >= max(1, (int) $q->training_question_mode));

        if ($candidates->isEmpty()) {
            return null;
        }

        $played = $bot->trainingAttempts()->pluck('quiz_id')->all();
        $fresh = $candidates->reject(fn ($q) => in_array($q->id, $played));

        return $this->dice->pick(($fresh->isNotEmpty() && $this->dice->chance(0.8) ? $fresh : $candidates)->values()->all());
    }

    private function isOffDay(User $bot, Carbon $at): bool
    {
        return BotAction::where('user_id', $bot->id)
            ->where('kind', BotAction::KIND_DAY)
            ->where('target_id', (int) $at->format('Ymd'))
            ->value('note') === 'off';
    }

    /** Quando giocare un gioco appena comparso: tra 2 e 48 ore, in un'ora "da persone". */
    private function scheduleGame(Carbon $now, ?Carbon $expires): ?Carbon
    {
        [$min, $max] = config('bots.game_delay_hours');
        $when = $this->activeHourAfter($now->copy()->addMinutes($this->dice->int($min * 60, $max * 60)), $now->copy()->addHours($min));

        if (! $expires || $when->lt($expires->copy()->subHour())) {
            return $when;
        }

        // Scade prima: un momento a caso tra fra mezz'ora e un'ora prima della scadenza.
        $latest = $expires->copy()->subHour();
        if ($latest->lte($now->copy()->addMinutes(30))) {
            return null;
        }

        return $now->copy()->addSeconds($this->dice->int(1800, (int) $now->diffInSeconds($latest)));
    }

    /** Stesso giorno di $moment, a un'ora pescata dalla distribuzione reale. */
    private function activeHour(Carbon $moment): Carbon
    {
        return $moment->copy()->setTime((int) $this->dice->weighted(config('bots.hour_weights')), $this->dice->int(0, 59), $this->dice->int(0, 59));
    }

    /**
     * Come activeHour, ma mai prima di $notBefore: se l'ora pescata cade
     * prima (stesso giorno, ora piu' bassa) si passa al giorno dopo.
     */
    private function activeHourAfter(Carbon $moment, Carbon $notBefore): Carbon
    {
        $t = $this->activeHour($moment);

        while ($t->lt($notBefore)) {
            $t->addDay();
        }

        return $t;
    }

    /** Un orario di oggi non ancora passato (se ne restano), altrimenti adesso. */
    private function timeToday(Carbon $now): Carbon
    {
        for ($i = 0; $i < 5; $i++) {
            $t = $this->activeHour($now);
            if ($t->gt($now)) {
                return $t;
            }
        }

        return $now->copy()->addMinutes($this->dice->int(1, 30));
    }

    private function record(User $bot, string $kind, ?int $target, Carbon $when, string $status = 'pending', ?string $note = null): void
    {
        try {
            BotAction::create([
                'user_id' => $bot->id,
                'kind' => $kind,
                'target_id' => $target,
                'scheduled_at' => $when,
                'status' => $status,
                'done_at' => $status === 'pending' ? null : $when,
                'note' => $note,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Gia' in agenda (due tick sovrapposti): niente da fare.
        }
    }
}

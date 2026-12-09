<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aggregazione punti per la classifica premi settimanale/mensile:
 * Quiz One Shot (quiz assegnati) + Minigiochi + bonus giornaliero di login.
 * Il Training NON è incluso (ha una classifica dedicata per categoria/singolo
 * training, isolata da questa). Midalario resta escluso (i suoi quiz hanno
 * `type` diverso da `assigned`). Usata sia dall'API utente sia dalla vista
 * admin, cosi i numeri restano sempre identici tra le due.
 */
class PeriodLeaderboardService
{
    private function completedAttemptsUnion()
    {
        $quizAttempts = DB::table('quiz_attempts')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->where('quizzes.type', 'assigned')
            ->where('quiz_attempts.completed', true)
            ->whereNotNull('quiz_attempts.finished_at')
            ->selectRaw("quiz_attempts.user_id, quiz_attempts.score, quiz_attempts.finished_at, 'quiz' as source");

        $minigiocoAttempts = DB::table('minigioco_attempts')
            ->where('completed', true)
            ->whereNotNull('finished_at')
            ->selectRaw("user_id, score, finished_at, 'minigioco' as source");

        $loginBonuses = DB::table('daily_login_bonuses')
            ->selectRaw("user_id, score, created_at as finished_at, 'login' as source");

        return $quizAttempts->unionAll($minigiocoAttempts)->unionAll($loginBonuses);
    }

    /**
     * Punti del periodo per un gruppo di utenti (stessi criteri della
     * classifica premi). Chi non ha punti non compare: valgono 0.
     *
     * @param  array<int>  $userIds
     * @return Collection<int, int> user_id => punti
     */
    public function pointsForUsers(array $userIds, Carbon $start, Carbon $end): Collection
    {
        if (! $userIds) {
            return collect();
        }

        return DB::query()
            ->fromSub($this->completedAttemptsUnion(), 'attempts')
            ->whereIn('attempts.user_id', $userIds)
            ->whereBetween('attempts.finished_at', [$start, $end])
            ->groupBy('attempts.user_id')
            ->selectRaw('attempts.user_id as user_id, SUM(attempts.score) as total_score')
            ->pluck('total_score', 'user_id')
            ->map(fn ($v) => (int) round((float) $v));
    }

    public function finishedDates(): Collection
    {
        return DB::query()
            ->fromSub($this->completedAttemptsUnion(), 'attempts')
            ->pluck('finished_at');
    }

    /**
     * Classifica del periodo. Con $humansOnly i profili gestiti da Midalot
     * (users.is_bot) vengono tolti: serve per premi e badge, che spettano solo
     * agli utenti veri. La classifica mostrata li include.
     */
    public function aggregate(Carbon $start, Carbon $end, bool $humansOnly = false): Collection
    {
        $rows = DB::query()
            ->fromSub($this->completedAttemptsUnion(), 'attempts')
            ->join('users', 'users.id', '=', 'attempts.user_id')
            ->whereBetween('attempts.finished_at', [$start, $end])
            ->when($humansOnly, fn ($q) => $q->where('users.is_bot', false))
            ->groupBy('attempts.user_id', 'users.nickname', 'users.avatar_url', 'users.avatar_frame', 'users.avatar_title')
            ->selectRaw("attempts.user_id as user_id, users.nickname as nickname, users.avatar_url as avatar_url, users.avatar_frame as avatar_frame, users.avatar_title as avatar_title, SUM(attempts.score) as total_score, SUM(CASE WHEN attempts.source != 'login' THEN 1 ELSE 0 END) as quizzes_completed")
            ->orderByDesc('total_score')
            ->limit(50)
            ->get()
            ->values();

        $badgesByUserId = BadgeService::forUserIds($rows->pluck('user_id'));

        return $rows->map(function ($row, $index) use ($badgesByUserId) {
            return [
                'position' => $index + 1,
                'user_id' => (int) $row->user_id,
                'nickname' => $row->nickname,
                'avatar_url' => $row->avatar_url,
                ...AvatarService::look($row->avatar_frame, $row->avatar_title),
                'total_score' => (int) $row->total_score,
                'quizzes_completed' => (int) $row->quizzes_completed,
                'badges' => $badgesByUserId->get((int) $row->user_id, []),
            ];
        });
    }
}

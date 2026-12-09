<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BotAction;
use App\Models\User;
use App\Services\Bots\BotEngine;
use App\Services\PeriodLeaderboardService;
use App\Services\XpService;

/**
 * Pagina admin dei profili gestiti da Midalot (docs/13-piano-bot-classifica.md):
 * posizione in classifica, fascia della taratura, ritratto, agenda e ultime
 * azioni, pausa per singolo bot. Visibile solo agli admin.
 */
class BotController extends Controller
{
    public function index(PeriodLeaderboardService $leaderboard, BotEngine $engine)
    {
        $now = now();
        $month = $leaderboard->aggregate($now->copy()->startOfMonth(), $now->copy()->endOfMonth());
        $week = $leaderboard->aggregate($now->copy()->startOfWeek(), $now->copy()->endOfWeek());
        $humansMonth = $leaderboard->aggregate($now->copy()->startOfMonth(), $now->copy()->endOfMonth(), humansOnly: true);

        $bots = User::where('is_bot', true)->orderBy('id')->get()->map(function (User $bot) use ($month, $week, $humansMonth, $engine, $leaderboard, $now) {
            $points = (int) ($leaderboard->pointsForUsers([$bot->id], $now->copy()->startOfMonth(), $now->copy()->endOfMonth())->get($bot->id) ?? 0);
            $weekPoints = (int) ($leaderboard->pointsForUsers([$bot->id], $now->copy()->startOfWeek(), $now->copy()->endOfWeek())->get($bot->id) ?? 0);
            $ceiling = $bot->bot_profile ? $engine->ceilingFor($bot, $now) : null;

            return [
                'user' => $bot,
                'level' => XpService::info((int) $bot->xp_total)['level'],
                'month_points' => $points,
                'month_position' => $month->firstWhere('user_id', $bot->id)['position'] ?? null,
                'humans_ahead' => $humansMonth->filter(fn ($r) => $r['total_score'] > $points)->count(),
                'week_points' => $weekPoints,
                'week_position' => $week->firstWhere('user_id', $bot->id)['position'] ?? null,
                'ceiling' => $ceiling,
                'in_band' => $ceiling !== null && $points >= $ceiling,
                'portrait_waiting' => BotAction::where('user_id', $bot->id)->where('kind', BotAction::KIND_PORTRAIT)->where('status', 'waiting')->exists(),
                'next' => BotAction::where('user_id', $bot->id)->where('status', 'pending')->orderBy('scheduled_at')->limit(6)->get(),
                'recent' => BotAction::where('user_id', $bot->id)->whereNotIn('kind', [BotAction::KIND_DAY])->whereIn('status', ['done', 'skipped', 'failed'])->orderByDesc('done_at')->limit(10)->get(),
                'failed_week' => BotAction::where('user_id', $bot->id)->where('status', 'failed')->where('done_at', '>=', $now->copy()->subDays(7))->count(),
            ];
        });

        return view('admin.bots.index', [
            'bots' => $bots,
            'enabled' => (bool) config('bots.enabled'),
            'profiles' => config('bots.profiles'),
        ]);
    }

    public function togglePause(User $user)
    {
        abort_unless($user->is_bot, 404);

        $user->forceFill(['bot_paused_at' => $user->bot_paused_at ? null : now()])->save();

        return back()->with('success', $user->bot_paused_at
            ? "{$user->nickname} e' in pausa: non gioca finche' non lo riattivi."
            : "{$user->nickname} e' di nuovo attivo.");
    }
}

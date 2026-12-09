<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FunnelCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Percorso visitatori": i contatori anonimi (visita, ruota, Training da ospite,
 * registrazione) e le iscrizioni vere, per periodo, confrontati con il periodo prima.
 */
class FunnelController extends Controller
{
    public const PERIODS = [7, 14, 30];

    public function index(Request $request)
    {
        $days = (int) $request->query('giorni', 14);
        if (! in_array($days, self::PERIODS, true)) {
            $days = 14;
        }

        $end = now()->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $prevEnd = $start->copy()->subDay();
        $prevStart = $prevEnd->copy()->subDays($days - 1);

        $current = $this->totals($start, $end);
        $previous = $this->totals($prevStart, $prevEnd);

        $users = fn (Carbon $a, Carbon $b, bool $verified = false) => DB::table('users')
            ->where('is_admin', false)
            ->where('is_bot', false)
            ->whereBetween('created_at', [$a->copy()->startOfDay(), $b->copy()->endOfDay()])
            ->when($verified, fn ($q) => $q->whereNotNull('email_verified_at'))
            ->count();

        $signups = ['current' => $users($start, $end), 'previous' => $users($prevStart, $prevEnd)];
        $verified = ['current' => $users($start, $end, true), 'previous' => $users($prevStart, $prevEnd, true)];

        $sources = DB::table('funnel_counts')
            ->where('event', 'visita')
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])
            ->select('source', DB::raw('SUM(hits) as total'))
            ->groupBy('source')
            ->orderByDesc('total')
            ->get();

        $daily = [];
        foreach (DB::table('funnel_counts')
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])
            ->select('day', 'event', DB::raw('SUM(hits) as total'))
            ->groupBy('day', 'event')
            ->get() as $row) {
            $daily[substr((string) $row->day, 0, 10)][$row->event] = (int) $row->total;
        }
        krsort($daily);

        $firstDay = DB::table('funnel_counts')->min('day');

        return view('admin.funnel.index', [
            'days' => $days,
            'periods' => self::PERIODS,
            'start' => $start,
            'end' => $end,
            'prevStart' => $prevStart,
            'prevEnd' => $prevEnd,
            'events' => FunnelCounter::EVENTS,
            'current' => $current,
            'previous' => $previous,
            'signups' => $signups,
            'verified' => $verified,
            'sources' => $sources,
            'daily' => $daily,
            'firstDay' => $firstDay ? Carbon::parse($firstDay) : null,
        ]);
    }

    /** Totale per evento tra due giorni (compresi). */
    private function totals(Carbon $a, Carbon $b): array
    {
        $rows = DB::table('funnel_counts')
            ->whereBetween('day', [$a->toDateString(), $b->toDateString()])
            ->select('event', DB::raw('SUM(hits) as total'))
            ->groupBy('event')
            ->pluck('total', 'event');

        $out = [];
        foreach (array_keys(FunnelCounter::EVENTS) as $event) {
            $out[$event] = (int) ($rows[$event] ?? 0);
        }

        return $out;
    }
}

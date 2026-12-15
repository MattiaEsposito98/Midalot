<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PrizeCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Calendario a premi in corso (Befana, estate...). */
class PrizeCalendarController extends Controller
{
    public function __construct(private PrizeCalendarService $calendars)
    {
    }

    /** Pubblica: i visitatori vedono le caselle, ma per aprirle serve l'account. */
    public function show(Request $request)
    {
        $user = $request->bearerToken() ? Auth::guard('sanctum')->user() : null;
        $calendar = $this->calendars->current();
        $preview = false;

        // Prossimo calendario: per tutti nei giorni di annuncio, prima in anteprima per gli admin.
        if (! $calendar && ($next = $this->calendars->upcoming())) {
            $preview = ! $next->isAnnounced();
            $calendar = ! $preview || $user?->is_admin ? $next : null;
        }

        return response()->json([
            'calendar' => $calendar ? $this->calendars->payload($calendar, $user, $preview) : null,
        ]);
    }

    public function open(Request $request)
    {
        $data = $request->validate(['position' => ['required', 'integer', 'min:1']]);
        $calendar = $this->calendars->current();

        if (! $calendar) {
            return response()->json(['message' => 'Il calendario non è più attivo.'], 422);
        }

        $user = $request->user();
        $reward = $this->calendars->open($user, $calendar, (int) $data['position']);

        return response()->json([
            'reward' => $reward,
            'calendar' => $this->calendars->payload($calendar, $user),
            'coins' => (int) $user->fresh()->coins,
        ]);
    }
}

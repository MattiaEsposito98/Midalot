<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PromoInteraction;
use App\Models\User;
use App\Services\FunnelCounter;
use Illuminate\Http\Request;

/**
 * Annuncio di Dimora3D in Home. Vale per tutti, anche senza login:
 * - ospiti: solo conteggi anonimi per giorno (visto, cliccato, nascosto);
 * - utenti collegati: gli stessi conteggi, piu' chi ha cliccato e chi l'ha nascosto.
 * Admin e utenti del team (config campaigns.excluded_nicknames) non entrano nei conteggi.
 */
class PromoController extends Controller
{
    /** Dopo "Nascondi" l'annuncio torna passati questi giorni (stesso valore in DimoraBanner/promo.js). */
    public const HIDDEN_DAYS = 7;

    /** L'utente collegato ha nascosto l'annuncio negli ultimi giorni? (agli ospiti ci pensa il browser) */
    public function show(Request $request)
    {
        $user = $this->currentUser($request);

        return response()->json([
            'closed' => $user !== null && PromoInteraction::where('user_id', $user->id)
                ->where('promo', PromoInteraction::DIMORA3D)
                ->where('closed_at', '>', now()->subDays(self::HIDDEN_DAYS))
                ->exists(),
        ]);
    }

    public function store(Request $request)
    {
        $event = $request->validate(['event' => ['required', 'string', 'in:vista,click,chiusa']])['event'];

        $user = $this->currentUser($request);
        $counted = ! $this->isTeamMember($user);

        if ($user && ($event === 'chiusa' || ($event === 'click' && $counted))) {
            $row = PromoInteraction::createOrFirst(['user_id' => $user->id, 'promo' => PromoInteraction::DIMORA3D]);

            if ($event === 'click') {
                $row->increment('clicks', 1, ['last_clicked_at' => now()]);
            } else {
                // Sempre l'ultima chiusura: se lo nasconde di nuovo i giorni ripartono.
                $row->update(['closed_at' => now()]);
            }
        }

        if ($counted) {
            FunnelCounter::hit("dimora3d_{$event}", $user ? 'utente' : 'ospite');
        }

        return response()->json([], 204);
    }

    private function currentUser(Request $request): ?User
    {
        return $request->bearerToken() ? auth('sanctum')->user() : null;
    }

    private function isTeamMember(?User $user): bool
    {
        return $user !== null && ((bool) $user->is_admin
            || in_array(mb_strtolower((string) $user->nickname), config('campaigns.excluded_nicknames', []), true));
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FunnelCounter;
use Illuminate\Http\Request;

class FunnelController extends Controller
{
    /** Riceve dal browser un passaggio del percorso (anonimo, senza cookie). */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'event' => ['required', 'string', 'in:' . implode(',', FunnelCounter::CLIENT_EVENTS)],
            'source' => ['nullable', 'string', 'max:80'],
        ]);

        // L'origine conta solo per la visita: per gli altri passaggi interessa il totale.
        $source = $validated['event'] === 'visita' ? ($validated['source'] ?? null) : null;

        FunnelCounter::hit($validated['event'], $source);

        return response()->json([], 204);
    }
}

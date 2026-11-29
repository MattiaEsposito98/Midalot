<?php

namespace App\Http\Controllers;

use App\Models\User;

class EmailPreferenceController extends Controller
{
    /**
     * Link "Non voglio piu' ricevere gli annunci dei Midalario" (firmato, dall'email):
     * disattiva solo gli annunci, non le email necessarie (verifica, password, promemoria
     * dei Midalario a cui ci si e' iscritti).
     */
    public function unsubscribeMidalario(User $user)
    {
        $user->forceFill(['midalario_emails' => false])->save();

        return response()->view('emails.unsubscribed', [
            'siteUrl' => config('app.frontend_url'),
        ]);
    }
}

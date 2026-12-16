<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Services\ClientInfobip;

/**
 * Envoi manuel d'un SMS via Infobip depuis l'interface.
 */
class SmsController extends Controller
{
    public function envoyer(Request $request, ClientInfobip $infobip): RedirectResponse
    {
        $donnees = $request->validate([
            'destinataire' => ['required', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:640'],
        ]);

        $resultat = $infobip->envoyerSms($donnees['destinataire'], $donnees['message']);

        return back()->with($resultat['ok'] ? 'succes' : 'alerte', $resultat['message']);
    }
}

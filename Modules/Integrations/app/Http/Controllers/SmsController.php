<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Services\ClientInfobip;
use Modules\Messages\Services\EnvoiDirect;
use Modules\Messages\Services\Expedition;

/**
 * Envoi manuel d'un SMS via Infobip depuis l'interface.
 */
class SmsController extends Controller
{
    public function envoyer(Request $request, ClientInfobip $infobip, Expedition $expedition): RedirectResponse
    {
        $donnees = $request->validate([
            'destinataire' => ['required', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:640'],
        ]);

        if (! $infobip->estConfigure()) {
            $numero = EnvoiDirect::numero($donnees['destinataire']);
            if (strlen($numero) < 8 || strlen($numero) > 15) {
                return back()->withInput()->with('alerte', 'Numéro invalide (format international, ex. 2250700000000).');
            }
            $expedition->garder('sms', $numero, $donnees['message']);

            return redirect()->route('messages.index')->with('alerte', Expedition::pasPret('sms'));
        }

        $resultat = $infobip->envoyerSms($donnees['destinataire'], $donnees['message']);

        return back()->with($resultat['ok'] ? 'succes' : 'alerte', $resultat['message']);
    }
}

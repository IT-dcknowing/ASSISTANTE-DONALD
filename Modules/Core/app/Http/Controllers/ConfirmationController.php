<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Models\AuditLog;
use Modules\Core\Services\CodeParMail;

/**
 * Ressaisie du mot de passe (et du code 2FA) avant une action sensible.
 */
class ConfirmationController extends Controller
{
    public function formulaire(Request $request): View
    {
        return view('core::auth.confirmation', ['doubleAuth' => $request->user()->doubleAuthActive(), 'parMail' => $request->user()->codeMailActif()]);
    }

    /**
     * Envoie un code pour cette confirmation ; la page n'en envoie jamais d'elle-même.
     */
    public function envoyerCode(Request $request, CodeParMail $codes): RedirectResponse
    {
        abort_unless($request->user()->codeMailActif(), 404);
        $envoi = $codes->envoyer($request->user(), (string) $request->user()->code_mail_adresse);

        return redirect()->route('core.confirmation')->with($envoi['ok'] ? 'succes' : 'alerte', $envoi['message']);
    }

    public function confirmer(Request $request): RedirectResponse
    {
        $utilisateur = $request->user();
        $donnees = $request->validate([
            'password' => ['required', 'string', 'max:255'],
            'code' => [$utilisateur->doubleAuthActive() ? 'required' : 'nullable', 'string', 'max:20'],
        ], [], ['password' => 'mot de passe']);

        $valide = Hash::check($donnees['password'], $utilisateur->password)
            && (! $utilisateur->doubleAuthActive() || $utilisateur->verifierDoubleAuth((string) $donnees['code']));

        if (! $valide) {
            AuditLog::noter('securite.confirmation_echouee', $utilisateur, acteur: 'systeme');

            return back()->withErrors(['password' => 'Confirmation refusée.']);
        }

        $request->session()->put(ExigerConfirmationRecente::CLE, time());
        AuditLog::noter('securite.confirmation', $utilisateur);

        return redirect()->intended(route('core.securite'));
    }
}

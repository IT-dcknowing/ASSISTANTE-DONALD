<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Core\Services\CodeParMail;

/**
 * Seconde étape de la connexion : code de l'application d'authentification,
 * code reçu par mail ou code de secours.
 */
class DoubleAuthController extends Controller
{
    public function formulaire(Request $request): View|RedirectResponse
    {
        $utilisateur = $this->enAttente($request);
        if ($utilisateur === null) {
            return redirect()->route('login');
        }

        return view('core::auth.double-auth', [
            'parMail' => $utilisateur->codeMailActif(),
            'application' => $utilisateur->applicationActive(),
            'envoi' => $request->session()->get('envoi_code'),
        ]);
    }

    public function renvoyer(Request $request, CodeParMail $codes): RedirectResponse
    {
        $utilisateur = $this->enAttente($request);
        if ($utilisateur === null || ! $utilisateur->codeMailActif()) {
            return redirect()->route('login');
        }

        $request->session()->put(AuthController::SESSION_2FA.'.expire', now()->addMinutes(CodeParMail::MINUTES)->timestamp);

        return redirect()->route('core.double-auth')->with('envoi_code', $codes->envoyer($utilisateur, (string) $utilisateur->code_mail_adresse));
    }

    public function verifier(Request $request): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $utilisateur = $this->enAttente($request);

        if ($utilisateur === null) {
            return redirect()->route('login')->withErrors(['email' => 'Session expirée, reconnectez-vous.']);
        }

        if (! $utilisateur->verifierDoubleAuth($code)) {
            $essais = $request->session()->increment('connexion.2fa_essais');
            AuditLog::noter('securite.double_auth_echouee', $utilisateur, acteur: 'systeme');

            if ($essais >= 5) {
                $request->session()->forget([AuthController::SESSION_2FA, 'connexion.2fa_essais']);

                return redirect()->route('login')->withErrors(['email' => 'Trop de codes erronés. Reconnectez-vous.']);
            }

            return back()->withErrors(['code' => 'Code invalide.']);
        }

        $souvenir = (bool) $request->session()->get(AuthController::SESSION_2FA.'.souvenir');
        $request->session()->forget('connexion.2fa_essais');

        return AuthController::ouvrirSession($request, $utilisateur, $souvenir);
    }

    private function enAttente(Request $request): ?User
    {
        $attente = $request->session()->get(AuthController::SESSION_2FA);

        if (! is_array($attente) || ($attente['expire'] ?? 0) < time()) {
            return null;
        }

        return User::query()->where('actif', true)->find($attente['id']);
    }
}

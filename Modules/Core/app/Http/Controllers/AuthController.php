<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Core\Services\CodeParMail;

/**
 * Connexion : limitation par adresse + IP, temps de réponse constant (pas
 * d'énumération des comptes), double authentification, journalisation.
 */
class AuthController extends Controller
{
    public const SESSION_2FA = 'connexion.2fa';

    private const TENTATIVES = 5;

    public function formulaire(): View
    {
        return view('core::auth.connexion');
    }

    public function connexion(Request $request, CodeParMail $codes): RedirectResponse
    {
        $identifiants = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ], [], ['password' => 'mot de passe']);

        $cle = 'connexion|'.Str::lower($identifiants['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($cle, self::TENTATIVES)) {
            AuditLog::noter('securite.connexion_bloquee', details: ['email' => $identifiants['email']], acteur: 'systeme');

            return back()->withErrors(['email' => 'Trop de tentatives. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.'])->onlyInput('email');
        }

        $utilisateur = User::query()->where('email', $identifiants['email'])->first();
        $valide = Hash::check($identifiants['password'], $utilisateur->password ?? self::empreinteLeurre());

        if (! $valide || ! $utilisateur->actif) {
            RateLimiter::hit($cle, 900);
            AuditLog::noter('securite.connexion_echouee', details: ['email' => $identifiants['email']], acteur: 'systeme');

            return back()->withErrors(['email' => 'Identifiants incorrects.'])->onlyInput('email');
        }

        RateLimiter::clear($cle);

        if ($utilisateur->doubleAuthActive()) {
            $request->session()->put(self::SESSION_2FA, [
                'id' => $utilisateur->id,
                'souvenir' => $request->boolean('souvenir'),
                'expire' => now()->addMinutes($utilisateur->codeMailActif() ? CodeParMail::MINUTES : 5)->timestamp,
            ]);
            $envoi = $utilisateur->codeMailActif() ? $codes->envoyer($utilisateur, (string) $utilisateur->code_mail_adresse) : null;

            return redirect()->route('core.double-auth')->with($envoi === null ? [] : ['envoi_code' => $envoi]);
        }

        return self::ouvrirSession($request, $utilisateur, $request->boolean('souvenir'));
    }

    public static function ouvrirSession(Request $request, User $utilisateur, bool $souvenir): RedirectResponse
    {
        Auth::login($utilisateur, $souvenir);
        $request->session()->forget(self::SESSION_2FA);
        $request->session()->regenerate();
        $request->session()->flash('afficher_bienvenue', true);
        $utilisateur->forceFill(['derniere_connexion_at' => now()])->save();
        AuditLog::noter('securite.connexion', $utilisateur);

        return redirect()->intended(route('taches.index'));
    }

    public function deconnexion(Request $request): RedirectResponse
    {
        AuditLog::noter('securite.deconnexion', $request->user());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->header('Clear-Site-Data', '"cache", "storage"');
    }

    /**
     * Empreinte factice : le temps de réponse est le même que le compte existe ou non.
     */
    private static function empreinteLeurre(): string
    {
        static $empreinte = null;

        return $empreinte ??= Hash::make(Str::random(32));
    }
}

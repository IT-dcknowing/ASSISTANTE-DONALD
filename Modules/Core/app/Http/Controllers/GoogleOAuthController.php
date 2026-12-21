<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Administration\Models\DriveGoogle;
use Modules\Administration\Services\Connexions;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\BoiteMailConfig;

/**
 * Connexion Google OAuth2 en un clic pour Google Drive et Gmail (sans copier de jetons à la main).
 */
class GoogleOAuthController extends Controller
{
    public function rediriger(Request $request, string $cible): RedirectResponse
    {
        abort_unless(in_array($cible, ['drive', 'mail', 'agenda'], true), 404);
        $this->verifierAcces($cible);

        $clientId = (string) config('agenda.google.client_id');
        $clientSecret = (string) config('agenda.google.client_secret');
        if ($clientId === '' || $clientSecret === '') {
            if (Gate::allows('administrer')) {
                return redirect()->route('admin.connexions.index', ['section' => 'google'])
                    ->with('alerte', 'Renseignez d’abord le Client ID et le Client secret Google ici (partagés entre Agenda, Drive et Mail).');
            }

            return redirect()->route('courriels.boites.index')
                ->with('alerte', 'Demandez au Super Admin de renseigner le Client ID et le Client secret Google dans Console Super Admin › Connexions › Google.');
        }

        $etat = Str::random(40);
        $retour = $request->query('retour') === 'admin' ? 'admin' : 'superadmin';
        $request->session()->put([
            'google_oauth_cible' => $cible,
            'google_oauth_state' => $etat,
            'google_oauth_retour' => $retour,
        ]);

        $scope = match ($cible) {
            'drive' => 'openid email profile https://www.googleapis.com/auth/drive',
            'mail' => 'openid email profile https://mail.google.com/',
            'agenda' => 'openid email profile https://www.googleapis.com/auth/calendar',
        };

        $parametres = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => route('google.oauth.callback'),
            'response_type' => 'code',
            'scope' => $scope,
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
            'state' => $etat,
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$parametres);
    }

    public function callback(Request $request, Connexions $connexions): RedirectResponse
    {
        $cible = (string) $request->session()->pull('google_oauth_cible', 'drive');
        $etatAttendu = (string) $request->session()->pull('google_oauth_state', '');
        $retour = (string) $request->session()->pull('google_oauth_retour', 'superadmin');
        $routeRetour = $retour === 'admin'
            ? 'core.mes-connexions'
            : match ($cible) {
                'mail' => 'courriels.boites.index',
                'agenda' => 'admin.connexions.index',
                default => 'admin.drives.index',
            };
        $paramsRetour = $retour === 'admin'
            ? []
            : ($cible === 'agenda' ? ['section' => 'google', 'sous' => 'google'] : []);

        if ($request->filled('error')) {
            return redirect()->route($routeRetour)->with('alerte', 'Connexion Google annulée : '.$request->string('error'));
        }

        if ($etatAttendu === '' || ! hash_equals($etatAttendu, (string) $request->string('state')) || ! $request->filled('code')) {
            return redirect()->route($routeRetour)->with('alerte', 'Session OAuth Google expirée ou invalide. Réessayez.');
        }

        $clientId = (string) config('agenda.google.client_id');
        $clientSecret = (string) config('agenda.google.client_secret');

        $jeton = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'code' => (string) $request->string('code'),
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => route('google.oauth.callback'),
            'grant_type' => 'authorization_code',
        ]);

        if ($jeton->failed() || ! $jeton->json('access_token')) {
            return redirect()->route($routeRetour)->with('alerte', 'Google n’a pas retourné de jeton d’accès. Vérifiez l’URI de redirection dans Google Cloud.');
        }

        $accessToken = (string) $jeton->json('access_token');
        $refreshToken = (string) ($jeton->json('refresh_token') ?? '');

        $profil = Http::withToken($accessToken)->timeout(15)->get('https://www.googleapis.com/oauth2/v2/userinfo')->json();
        $email = trim((string) ($profil['email'] ?? ''));
        $nom = trim((string) ($profil['name'] ?? ''));

        if ($email === '') {
            return redirect()->route($routeRetour)->with('alerte', 'Impossible de récupérer l’adresse e-mail du compte Google.');
        }

        if ($cible === 'mail') {
            $existante = BoiteMailConfig::query()->where('fournisseur', 'google')->where('identifiant', $email)->first();
            $tokenFinal = $refreshToken !== '' ? $refreshToken : ($existante?->oauth_refresh_token ?? '');
            if ($tokenFinal === '') {
                return redirect()->route($routeRetour)->with('alerte', 'Google n’a pas renvoyé de refresh token. Réessayez en acceptant toutes les permissions.');
            }

            $boite = BoiteMailConfig::query()->updateOrCreate(
                ['fournisseur' => 'google', 'identifiant' => $email],
                [
                    'libelle' => $nom !== '' ? "Google · {$nom}" : "Google · {$email}",
                    'serveur' => 'imap.gmail.com',
                    'port' => 993,
                    'oauth_refresh_token' => $tokenFinal,
                    'dossier' => $existante?->dossier ?: 'INBOX',
                    'actif' => true,
                ],
            );

            AuditLog::noter('courriels.boite_google_oauth', $boite, ['email' => $email]);

            return redirect()->route($routeRetour, $paramsRetour)->with('succes', "Compte Google « {$email} » connecté.");
        }

        if ($cible === 'agenda') {
            $tokenFinal = $refreshToken !== '' ? $refreshToken : (string) config('agenda.google.refresh_token');
            if ($tokenFinal === '') {
                return redirect()->route($routeRetour, $paramsRetour)->with('alerte', 'Google n’a pas renvoyé de refresh token pour Agenda. Réessayez.');
            }
            $cleCible = filled(config('agenda.google.refresh_token')) && ! filled(config('agenda.google.refresh_token_2'))
                ? 'agenda.google.refresh_token_2'
                : 'agenda.google.refresh_token';
            $connexions->enregistrer('google', [$cleCible => $tokenFinal], [], $request->user()?->id);
            AuditLog::noter('admin.agenda_google_oauth', null, ['email' => $email, 'cle' => $cleCible]);

            return redirect()->route($routeRetour, $paramsRetour)
                ->with('succes', "Google Agenda « {$email} » connecté en 1 clic.");
        }

        $existant = DriveGoogle::query()->where('email', $email)->first();
        $tokenFinal = $refreshToken !== '' ? $refreshToken : ($existant?->refresh_token ?? '');
        if ($tokenFinal === '') {
            return redirect()->route($routeRetour, $paramsRetour)->with('alerte', 'Google n’a pas renvoyé de refresh token pour Drive. Réessayez.');
        }

        $drive = DriveGoogle::query()->updateOrCreate(
            ['email' => $email],
            [
                'type' => 'google',
                'libelle' => $nom !== '' ? "Drive · {$nom}" : "Drive · {$email}",
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'refresh_token' => $tokenFinal,
                'actif' => true,
            ],
        );

        AuditLog::noter('admin.drive_google_oauth', $drive, ['email' => $email]);

        return redirect()->route($routeRetour, $paramsRetour)->with('succes', "Google Drive « {$email} » connecté.");
    }

    private function verifierAcces(string $cible): void
    {
        abort_unless(Gate::allows('administrer') || Gate::allows('lire-courriels'), 403);
    }
}

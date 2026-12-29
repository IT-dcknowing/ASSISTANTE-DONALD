<?php

namespace Modules\Courriels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Core\Support\Configuration;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\AccesOAuth;
use Modules\Courriels\Services\Boites;
use Modules\Courriels\Services\ConnexionBoite;
use Modules\Courriels\Support\Fournisseur;
use Throwable;

/**
 * Connexion Microsoft en un clic, pour lire une boîte Hotmail ou Outlook.com.
 */
class MicrosoftOAuthController extends Controller
{
    private const SESSION = 'microsoft_oauth';

    public function rediriger(Request $request, BoiteMailConfig $boite): RedirectResponse
    {
        $this->verifierAcces();
        abort_unless($boite->fournisseur === Fournisseur::MICROSOFT, 404);
        if ($boite->en_attente) {
            return $this->retour()->with('alerte', $boite->etatEnClair());
        }

        if (blank(config('courriels.microsoft.client_id')) || blank(config('courriels.microsoft.client_secret'))) {
            return Gate::allows('administrer')
                ? redirect()->route('admin.connexions.index', ['section' => 'mail', 'sous' => 'microsoft'])->with('alerte', 'Renseignez d’abord l’application Microsoft ici.')
                : redirect()->route('core.mes-connexions')->with('alerte', Configuration::PAS_TERMINEE.' : l’accès Microsoft de Donalde reste à créer. Les étapes sont sur la ligne du compte.');
        }

        $etat = Str::random(40);
        // Preuve PKCE : le code reçu ne peut être échangé que par cette session.
        $preuve = Str::random(64);
        $request->session()->put(self::SESSION, array_slice([...(array) $request->session()->get(self::SESSION, []), $etat => ['boite' => $boite->id, 'preuve' => $preuve]], -5, null, true));

        return redirect()->away(AccesOAuth::microsoft($boite->identifiant, 'authorize').'?'.http_build_query([
            'client_id' => config('courriels.microsoft.client_id'),
            'response_type' => 'code',
            'response_mode' => 'query',
            'redirect_uri' => route('microsoft.oauth.callback'),
            'scope' => config('courriels.microsoft.acces'),
            'login_hint' => $boite->identifiant,
            'prompt' => 'select_account',
            'state' => $etat,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $preuve, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]));
    }

    public function callback(Request $request, ConnexionBoite $connexion, Boites $boites): RedirectResponse
    {
        $this->verifierAcces();
        $demandes = (array) $request->session()->get(self::SESSION, []);
        $etat = (string) $request->string('state');
        $demande = $etat !== '' ? ($demandes[$etat] ?? null) : null;
        unset($demandes[$etat]);
        $request->session()->put(self::SESSION, $demandes);
        $boite = $demande !== null ? BoiteMailConfig::query()->where('fournisseur', Fournisseur::MICROSOFT)->find($demande['boite']) : null;

        if ($boite === null) {
            return $this->retour()->with('alerte', 'Cette demande de connexion a expiré. Cliquez de nouveau sur « Connecter avec Microsoft ».');
        }
        if ($request->filled('error')) {
            return $this->retour()->with('alerte', $request->string('error')->toString() === 'access_denied'
                ? 'Microsoft n’a pas donné l’accès : la demande a été annulée.'
                : 'Microsoft a refusé la connexion ('.Str::limit((string) $request->string('error'), 60).'). Vérifiez l’application Microsoft dans la console.');
        }

        $reponse = Http::asForm()->timeout(20)->post(AccesOAuth::microsoft($boite->identifiant, 'token'), [
            'client_id' => config('courriels.microsoft.client_id'),
            'client_secret' => config('courriels.microsoft.client_secret'),
            'code' => (string) $request->string('code'),
            'redirect_uri' => route('microsoft.oauth.callback'),
            'grant_type' => 'authorization_code',
            'code_verifier' => $demande['preuve'],
            'scope' => config('courriels.microsoft.acces'),
        ]);
        $acces = $reponse->json('access_token');
        $autorisation = $reponse->json('refresh_token');
        if ($reponse->failed() || ! is_string($acces) || ! is_string($autorisation)) {
            return $this->retour()->with('alerte', self::raison($reponse));
        }

        $choisie = $this->adresse((string) $reponse->json('id_token'));
        if (($choisie === null || ! Fournisseur::memeAdresse($choisie, $boite->identifiant)) && ! $this->ouvre($boites, $boite, $acces)) {
            return $this->retour()->with('alerte', 'Vous avez choisi '.($choisie ?? 'un autre compte').", mais cette ligne est pour {$boite->identifiant}. Rien n’a été changé : cliquez de nouveau et choisissez {$boite->identifiant}.");
        }

        $resultat = $connexion->parAutorisation($boite, $autorisation);
        if ($resultat['ok']) {
            $connexion->lireMaintenant();
        }

        return $this->retour()->with($resultat['ok'] ? 'succes' : 'alerte', $resultat['message']);
    }

    /**
     * Ce qu'il faut corriger, d'après le code d'erreur de Microsoft (AADSTS…).
     */
    private static function raison(Response $reponse): string
    {
        $codes = array_map(intval(...), (array) $reponse->json('error_codes'));

        return match (true) {
            in_array(7000222, $codes, true) => 'Le secret Microsoft est périmé : créez-en un nouveau dans Entra, puis collez sa colonne « Value » dans la console.',
            in_array(7000215, $codes, true), $reponse->json('error') === 'invalid_client' => 'Microsoft refuse le secret collé dans la console. Il faut la colonne « Value », pas « Secret ID ».',
            in_array(700016, $codes, true), $reponse->json('error') === 'unauthorized_client' => 'Microsoft ne reconnaît pas l’ID d’application collé dans la console, ou l’application n’accepte pas les comptes personnels.',
            default => 'Microsoft n’a pas donné d’accès. Vérifiez l’ID, le secret et l’adresse de retour, puis cliquez de nouveau.',
        };
    }

    /**
     * Adresse du compte choisi. Le jeton d'identité vient directement de Microsoft, en HTTPS.
     */
    private function adresse(string $jeton): ?string
    {
        $contenu = json_decode((string) base64_decode(strtr(explode('.', $jeton)[1] ?? '', '-_', '+/')), true);
        $adresse = $contenu['email'] ?? $contenu['preferred_username'] ?? null;

        return is_string($adresse) && str_contains($adresse, '@') ? mb_strtolower($adresse) : null;
    }

    /**
     * Un compte Microsoft peut avoir plusieurs adresses : s'il ouvre bien la boîte attendue, c'est le bon.
     */
    private function ouvre(Boites $boites, BoiteMailConfig $boite, string $acces): bool
    {
        try {
            $boites->essayer([...$boite->versConfigImap(), 'mot_de_passe' => null, 'jeton' => fn (): string => $acces]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function retour(): RedirectResponse
    {
        return redirect()->route(Gate::allows('administrer') ? 'courriels.boites.index' : 'core.mes-connexions');
    }

    private function verifierAcces(): void
    {
        abort_unless(Gate::allows('administrer') || Gate::allows('lire-courriels'), 403);
    }
}

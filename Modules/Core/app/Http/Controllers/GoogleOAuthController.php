<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Administration\Models\DriveGoogle;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Configuration;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\AccesOAuth;
use Modules\Courriels\Services\ConnexionBoite;
use Modules\Courriels\Support\Fournisseur;

/**
 * Connexion Google en un clic. « compte » relie d'un coup les mails, l'agenda
 * et le Drive d'une adresse ; « mail », « agenda » et « drive » n'en relient qu'un.
 */
class GoogleOAuthController extends Controller
{
    private const ACCES = [
        'mail' => 'https://mail.google.com/',
        'agenda' => 'https://www.googleapis.com/auth/calendar',
        'drive' => 'https://www.googleapis.com/auth/drive',
    ];

    private const NOMS = ['mail' => 'les mails', 'agenda' => 'l’agenda', 'drive' => 'le Drive'];

    private const SESSION = 'google_oauth';

    public function rediriger(Request $request, string $cible, PlacesAgenda $places): RedirectResponse
    {
        abort_unless($cible === 'compte' || isset(self::ACCES[$cible]), 404);
        $this->verifierAcces();

        $clientId = (string) config('agenda.google.client_id');
        if ($clientId === '' || blank(config('agenda.google.client_secret'))) {
            return Gate::allows('administrer')
                ? redirect()->route('admin.connexions.index', ['section' => 'google'])->with('alerte', 'Renseignez d’abord le Client ID et le Client secret Google ici (partagés entre Agenda, Drive et Mail).')
                : redirect()->route('core.mes-connexions')->with('alerte', Configuration::PAS_TERMINEE.' : l’accès Google de Donalde reste à créer dans la console.');
        }

        $boite = $request->filled('boite') ? BoiteMailConfig::query()->where('fournisseur', Fournisseur::GOOGLE)->findOrFail((int) $request->query('boite')) : null;
        if ($boite?->en_attente) {
            return redirect()->route('core.mes-connexions')->with('alerte', $boite->etatEnClair());
        }
        // Reconnecter un agenda ou un Drive seul : on attend le même compte qu'avant.
        $acces = $boite === null && $request->filled('acces') ? (int) $request->query('acces') : null;
        $attendue = $boite?->identifiant ?? match (true) {
            $acces === null => null,
            $cible === 'drive' => DriveGoogle::query()->findOrFail($acces)->email,
            $cible === 'agenda' => $places->etat()[$acces]['adresse'] ?? null,
            default => null,
        };

        // Une demande par clic : ouvrir deux connexions à la suite ne les mélange pas.
        $etat = Str::random(40);
        $request->session()->put(self::SESSION, array_slice([...(array) $request->session()->get(self::SESSION, []), $etat => [
            'cible' => $cible,
            'boite' => $boite?->id,
            'acces' => $acces,
            'adresse' => $attendue,
            'retour' => $request->query('retour') === 'admin' ? 'admin' : 'superadmin',
        ]], -5, null, true));

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(array_filter([
            'client_id' => $clientId,
            'redirect_uri' => route('google.oauth.callback'),
            'response_type' => 'code',
            'scope' => 'openid email profile '.implode(' ', $cible === 'compte' ? self::ACCES : [self::ACCES[$cible]]),
            'access_type' => 'offline',
            // Une adresse attendue est proposée d'office ; sinon la personne choisit son compte.
            'prompt' => $attendue === null ? 'consent select_account' : 'consent',
            'login_hint' => $attendue,
            'include_granted_scopes' => 'true',
            'state' => $etat,
        ])));
    }

    public function callback(Request $request, ConnexionBoite $connexion, PlacesAgenda $places): RedirectResponse
    {
        $this->verifierAcces();
        $demandes = (array) $request->session()->get(self::SESSION, []);
        $etat = (string) $request->string('state');
        $demande = $etat !== '' ? ($demandes[$etat] ?? null) : null;
        unset($demandes[$etat]);
        $request->session()->put(self::SESSION, $demandes);

        if ($demande === null) {
            return $this->retour(null)->with('alerte', 'Cette demande de connexion a expiré. Cliquez de nouveau sur « Connecter avec Google ».');
        }
        if ($request->filled('error')) {
            return $this->retour($demande)->with('alerte', $request->string('error')->toString() === 'access_denied'
                ? 'Google n’a pas donné l’accès : la demande a été annulée, ou ce compte n’est pas encore autorisé dans l’application Google.'
                : 'Google a refusé la connexion ('.Str::limit((string) $request->string('error'), 60).').');
        }

        $reponse = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'code' => (string) $request->string('code'),
            'client_id' => (string) config('agenda.google.client_id'),
            'client_secret' => (string) config('agenda.google.client_secret'),
            'redirect_uri' => route('google.oauth.callback'),
            'grant_type' => 'authorization_code',
        ]);
        if ($reponse->failed() || ! $reponse->json('access_token')) {
            return $this->retour($demande)->with('alerte', 'Google n’a pas retourné de jeton d’accès. Vérifiez l’URI de redirection dans Google Cloud.');
        }

        $profil = Http::withToken((string) $reponse->json('access_token'))->timeout(15)->get('https://www.googleapis.com/oauth2/v2/userinfo')->json();
        $email = mb_strtolower(trim((string) ($profil['email'] ?? '')));
        $nom = trim((string) ($profil['name'] ?? ''));
        if ($email === '') {
            return $this->retour($demande)->with('alerte', 'Impossible de récupérer l’adresse e-mail du compte Google.');
        }

        $boite = $demande['boite'] !== null ? BoiteMailConfig::query()->find($demande['boite']) : null;
        $attendue = $demande['adresse'];
        if ($attendue !== null && ! Fournisseur::memeAdresse($attendue, $email)) {
            return $this->retour($demande)->with('alerte', "Vous avez choisi {$email}, mais cette ligne est pour {$attendue}. Rien n’a été changé : cliquez de nouveau et choisissez {$attendue}.");
        }

        $jeton = (string) $reponse->json('refresh_token');
        if ($jeton === '') {
            return $this->retour($demande)->with('alerte', 'Google n’a pas renvoyé d’autorisation durable. Réessayez en acceptant toutes les permissions.');
        }

        // La personne peut décocher des accès sur l'écran de Google.
        $demandes = $demande['cible'] === 'compte' ? array_keys(self::ACCES) : [$demande['cible']];
        $accordes = $reponse->json('scope') === null ? $demandes : array_values(array_filter($demandes, fn (string $c): bool => in_array(self::ACCES[$c], explode(' ', (string) $reponse->json('scope')), true)));

        $alertes = [];
        $relies = [];
        foreach ($accordes as $acces) {
            $probleme = match ($acces) {
                'mail' => $this->relierMail($connexion, $boite, $email, $nom, $jeton, AccesOAuth::finAnnoncee($reponse->json('refresh_token_expires_in'))),
                'agenda' => $this->relierAgenda($places, $email, $jeton, $request->user()?->id),
                'drive' => $this->relierDrive($email, $nom, $jeton, $demande['cible'] === 'drive' ? $demande['acces'] : null),
            };
            $probleme === null ? $relies[] = self::NOMS[$acces] : $alertes[] = $probleme;
        }
        $refuses = array_map(fn (string $c): string => self::NOMS[$c], array_diff($demandes, $accordes));
        if ($refuses !== []) {
            $alertes[] = 'Vous n’avez pas autorisé '.implode(', ', $refuses).' : reconnectez le compte et cochez toutes les cases sur l’écran de Google.';
        }

        $retour = $this->retour($demande);
        if ($relies !== []) {
            $retour->with('succes', "« {$email} » : ".implode(', ', $relies).(count($relies) > 1 ? ' sont reliés.' : ' est relié.'));
        }

        return $alertes === [] ? $retour : $retour->with('alerte', implode(' ', $alertes));
    }

    private function relierMail(ConnexionBoite $connexion, ?BoiteMailConfig $boite, string $email, string $nom, string $jeton, ?Carbon $jusquAu): ?string
    {
        $boite ??= BoiteMailConfig::query()->where('fournisseur', Fournisseur::GOOGLE)->get()
            ->first(fn (BoiteMailConfig $b): bool => Fournisseur::memeAdresse($b->identifiant, $email))
            ?? BoiteMailConfig::query()->create([
                'fournisseur' => Fournisseur::GOOGLE,
                'libelle' => Str::limit($nom !== '' ? "Google · {$nom}" : "Google · {$email}", 97, ''),
                'serveur' => 'imap.gmail.com',
                'port' => 993,
                'identifiant' => $email,
                'dossier' => 'INBOX',
                'actif' => false,
            ]);

        $resultat = $connexion->parAutorisation($boite, $jeton, $jusquAu);
        AuditLog::noter('courriels.boite_google_oauth', $boite, ['email' => $email]);
        if (! $resultat['ok']) {
            return $resultat['message'];
        }
        $connexion->lireMaintenant();

        return null;
    }

    private function relierAgenda(PlacesAgenda $places, string $email, string $jeton, ?int $auteur): ?string
    {
        $place = $places->relier($email, $jeton, $auteur);
        if ($place === null) {
            return 'L’agenda n’est pas relié : deux autres comptes occupent déjà les deux places. Déliez-en un d’abord.';
        }
        AuditLog::noter('admin.agenda_google_oauth', null, ['email' => $email, 'place' => $place]);
        defer(function () use ($places): void {
            Artisan::call('donald:agenda:lire');
            $places->pousserAVenir();
        }, 'lecture-agenda');

        return null;
    }

    private function relierDrive(string $email, string $nom, string $jeton, ?int $remplace): ?string
    {
        // Un ancien Drive peut ne pas avoir d'adresse : reconnecté, il garde sa ligne.
        $drive = DriveGoogle::query()->where('email', $email)->first() ?? ($remplace !== null ? DriveGoogle::query()->find($remplace) : null) ?? new DriveGoogle;
        $drive->fill([
            'email' => $email,
            'type' => 'google',
            'libelle' => Str::limit($nom !== '' ? "Drive · {$nom}" : "Drive · {$email}", 117, ''),
            'client_id' => (string) config('agenda.google.client_id'),
            'client_secret' => (string) config('agenda.google.client_secret'),
            'refresh_token' => $jeton,
            'actif' => true,
            'acces_refuse' => false,
        ])->save();
        AuditLog::noter('admin.drive_google_oauth', $drive, ['email' => $email]);

        return null;
    }

    /**
     * @param  array{cible: string, boite: ?int, acces: ?int, adresse: ?string, retour: string}|null  $demande
     */
    private function retour(?array $demande): RedirectResponse
    {
        if (! Gate::allows('administrer') || ($demande['retour'] ?? null) === 'admin') {
            return redirect()->route('core.mes-connexions');
        }

        return match ($demande['cible'] ?? null) {
            'drive' => redirect()->route('admin.drives.index'),
            'agenda' => redirect()->route('admin.connexions.index', ['section' => 'google', 'sous' => 'google']),
            default => redirect()->route('courriels.boites.index'),
        };
    }

    private function verifierAcces(): void
    {
        abort_unless(Gate::allows('administrer') || Gate::allows('lire-courriels'), 403);
    }
}

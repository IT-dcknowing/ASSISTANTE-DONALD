<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Administration\Models\DriveGoogle;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\AccesOAuth;
use Modules\Courriels\Services\ComptesRelies;
use Modules\Courriels\Services\ConnexionBoite;
use Modules\Courriels\Services\ControleConnexions;
use Modules\Courriels\Support\Fournisseur;

/**
 * Page du propriétaire : ses adresses déjà préparées, leur état réel, et un
 * seul geste pour chacune (un clic, ou son mot de passe).
 */
class MesConnexionsController extends Controller
{
    public function index(ComptesRelies $comptes): View
    {
        return view('core::pages.mes-connexions', $comptes->lister());
    }

    public function motDePasse(Request $request, BoiteMailConfig $boite, ConnexionBoite $connexion): RedirectResponse
    {
        abort_if($boite->fournisseur === Fournisseur::MICROSOFT, 404);

        $donnees = $request->validate([
            'mot_de_passe' => ['required', 'string', 'max:255'],
            'serveur' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9.-]+$/i'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
        ], ['serveur.regex' => 'Le serveur est un nom comme mail.exemple.com, sans https ni barre oblique.']);

        // Google affiche ses mots de passe d'application en quatre groupes séparés par des espaces.
        $motDePasse = $boite->fournisseur === Fournisseur::GOOGLE ? (string) preg_replace('/\s+/', '', $donnees['mot_de_passe']) : $donnees['mot_de_passe'];
        $resultat = $connexion->parMotDePasse($boite, $motDePasse, $donnees['serveur'], (int) $donnees['port']);
        if ($resultat['ok']) {
            $connexion->lireMaintenant();
        }

        return redirect()->route('core.mes-connexions')->with($resultat['ok'] ? 'succes' : 'alerte', $resultat['message']);
    }

    public function verifier(ControleConnexions $controle, ConnexionBoite $connexion): RedirectResponse
    {
        set_time_limit(180);
        $lignes = collect($controle->controler())->whereNotNull('ok');
        $pannes = $lignes->where('ok', false);
        $connexion->lireMaintenant();

        return redirect()->route('core.mes-connexions')->with(...match (true) {
            $lignes->isEmpty() => ['alerte', 'Aucun compte n’est encore connecté.'],
            $pannes->isEmpty() => ['succes', 'Tout répond. Je lis les nouveaux messages.'],
            default => ['alerte', $pannes->count().' accès à revoir : '.$pannes->map(fn (array $l): string => "{$l['quoi']} de {$l['adresse']}")->implode(', ').'.'],
        });
    }

    /**
     * Oublie l'accès sans effacer ce qui a déjà été lu.
     */
    public function delier(Request $request, string $type, int $id, PlacesAgenda $places, AccesOAuth $acces): RedirectResponse
    {
        $message = 'Compte déconnecté. Les messages déjà lus restent.';
        switch ($type) {
            case 'compte':
                $boite = BoiteMailConfig::query()->findOrFail($id);
                $acces->oublier($boite);
                $boite->deconnecter();
                if ($boite->fournisseur === Fournisseur::GOOGLE) {
                    DriveGoogle::query()->whereNotNull('email')->get()
                        ->filter(fn (DriveGoogle $d): bool => Fournisseur::memeAdresse((string) $d->email, $boite->identifiant))->each(fn (DriveGoogle $d) => $d->delete());
                    if (($place = $places->placeDe($boite->identifiant)) !== null) {
                        $places->delier($place, $request->user()->id);
                    }
                }
                break;
            case 'drive':
                DriveGoogle::query()->findOrFail($id)->delete();
                $message = 'Drive délié.';
                break;
            case 'agenda':
                abort_unless(in_array($id, range(1, PlacesAgenda::NOMBRE), true), 404);
                if ($places->vientDuEnv($id)) {
                    return back()->with('alerte', 'Cet agenda est réglé dans le fichier .env du serveur : il se retire là-bas.');
                }
                $places->delier($id, $request->user()->id);
                $message = 'Agenda délié.';
                break;
            default:
                abort(404);
        }

        AuditLog::noter('connexion.deliee', null, ['type' => $type, 'id' => $id]);

        return redirect()->route('core.mes-connexions')->with('succes', $message);
    }
}

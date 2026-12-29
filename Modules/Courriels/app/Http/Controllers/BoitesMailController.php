<?php

namespace Modules\Courriels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Enums\EtatBoite;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\ClientImap;
use Modules\Courriels\Support\Fournisseur;
use Throwable;

/**
 * Gestion des boîtes mail par le super administrateur. Une boîte enregistrée sans
 * mot de passe est seulement préparée : le propriétaire la connecte lui-même.
 */
class BoitesMailController extends Controller
{
    public function index(): View
    {
        $boites = BoiteMailConfig::query()->orderBy('fournisseur')->orderBy('id')->get();
        $limiteAtteinte = $boites->count() >= BoiteMailConfig::LIMITE;

        return view('courriels::pages.boites', compact('boites', 'limiteAtteinte'));
    }

    public function store(Request $request): RedirectResponse
    {
        if (BoiteMailConfig::query()->count() >= BoiteMailConfig::LIMITE) {
            return back()->with('alerte', 'Limite de '.BoiteMailConfig::LIMITE.' boîtes mail atteinte.');
        }

        $donnees = $request->validate([
            'fournisseur' => ['required', 'in:dck,google,microsoft'],
            'libelle' => ['required', 'string', 'max:100'],
            'serveur' => ['required', 'string', 'max:150'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'identifiant' => ['required', 'email', 'max:180'],
            'mot_de_passe' => ['nullable', 'string', 'max:500'],
            'dossier' => ['nullable', 'string', 'max:80'],
        ]);

        $adresse = trim($donnees['identifiant']);
        if (BoiteMailConfig::query()->get()->contains(fn (BoiteMailConfig $b): bool => Fournisseur::memeAdresse($b->identifiant, $adresse))) {
            return back()->withInput($request->except('mot_de_passe'))->with('alerte', "« {$adresse} » est déjà dans la liste.");
        }
        $motDePasse = $donnees['fournisseur'] === Fournisseur::MICROSOFT ? null : ($donnees['mot_de_passe'] ?? null);

        $boite = BoiteMailConfig::query()->create([
            'fournisseur' => $donnees['fournisseur'],
            'libelle' => trim($donnees['libelle']),
            'serveur' => trim($donnees['serveur']),
            'port' => (int) $donnees['port'],
            'identifiant' => $adresse,
            'mot_de_passe' => $motDePasse,
            'dossier' => trim((string) ($donnees['dossier'] ?? '')) ?: 'INBOX',
            'actif' => filled($motDePasse),
        ]);

        AuditLog::noter('courriels.boite_ajoutee', $boite, ['fournisseur' => $boite->fournisseur, 'identifiant' => $boite->identifiant]);

        if ($request->input('_retour') === 'connexions') {
            return redirect()->route('admin.connexions.index', ['section' => 'mail', 'sous' => 'boites'])->with('succes', "Boîte « {$boite->libelle} » ajoutée.");
        }

        return redirect()->route('courriels.boites.index')->with('succes', "Boîte « {$boite->libelle} » ajoutée.");
    }

    public function basculer(BoiteMailConfig $boite): RedirectResponse
    {
        if ($boite->en_attente || (! $boite->actif && ! $boite->aUnAcces())) {
            return back()->with('alerte', "« {$boite->libelle} » n’est pas encore connectée : le propriétaire le fait depuis sa page Connexions.");
        }
        $boite->update(['actif' => ! $boite->actif]);

        return back()->with('succes', $boite->actif ? "Boîte « {$boite->libelle} » activée." : "Boîte « {$boite->libelle} » mise en pause.");
    }

    public function attente(BoiteMailConfig $boite): RedirectResponse
    {
        if ($boite->etat() === EtatBoite::Connectee) {
            return back()->with('alerte', "« {$boite->identifiant} » est connectée et marche : je n’y touche pas.");
        }
        $boite->mettreEnAttente();
        AuditLog::noter('courriels.boite_en_attente', $boite, ['identifiant' => $boite->identifiant]);

        return back()->with('succes', "« {$boite->identifiant} » : configuration pas terminée. Ni lecture, ni alerte, ni bouton pour le propriétaire tant que le serveur n’est pas donné.");
    }

    public function lever(Request $request, BoiteMailConfig $boite): RedirectResponse
    {
        $donnees = $request->validate([
            'serveur' => ['required', 'string', 'regex:'.BoiteMailConfig::NOM_DE_SERVEUR],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
        ], ['serveur.regex' => 'Le serveur est un nom comme mail.exemple.com, sans https ni barre oblique.']);
        if (! $boite->en_attente) {
            return back()->with('alerte', "« {$boite->identifiant} » n’attend pas de serveur.");
        }
        $boite->leverAttente($donnees['serveur'], (int) $donnees['port']);
        AuditLog::noter('courriels.boite_attente_levee', $boite, ['identifiant' => $boite->identifiant]);

        return back()->with('succes', "« {$boite->identifiant} » : {$boite->etat()->libelle()}. {$boite->etatEnClair()}");
    }

    public function dossiers(Request $request): JsonResponse
    {
        if ($request->filled('boite_id')) {
            $boite = BoiteMailConfig::query()->findOrFail((int) $request->input('boite_id'));
            $config = $boite->versConfigImap();
        } else {
            $donnees = $request->validate([
                'serveur' => ['required', 'string', 'max:150'],
                'port' => ['required', 'integer', 'min:1', 'max:65535'],
                'identifiant' => ['required', 'email', 'max:180'],
                'mot_de_passe' => ['required', 'string', 'max:500'],
            ]);
            $config = [
                'serveur' => trim($donnees['serveur']),
                'port' => (int) $donnees['port'],
                'identifiant' => trim($donnees['identifiant']),
                'mot_de_passe' => $donnees['mot_de_passe'],
                'dossier' => 'INBOX',
                'delai' => 15,
            ];
        }

        try {
            $dossiers = (new ClientImap($config))->listerDossiers();

            return response()->json(['ok' => true, 'dossiers' => $dossiers]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'erreur' => $e->getMessage()], 422);
        }
    }
}

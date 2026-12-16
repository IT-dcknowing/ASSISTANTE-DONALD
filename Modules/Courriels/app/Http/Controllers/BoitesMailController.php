<?php

namespace Modules\Courriels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\BoiteMailConfig;

/**
 * Gestion des boîtes mail IMAP (jusqu'à 4 boîtes : Mail DCK et Mail Google).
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
            'fournisseur' => ['required', 'in:dck,google'],
            'libelle' => ['required', 'string', 'max:100'],
            'serveur' => ['required', 'string', 'max:150'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'identifiant' => ['required', 'email', 'max:180'],
            'mot_de_passe' => ['required', 'string', 'max:500'],
            'dossier' => ['nullable', 'string', 'max:80'],
        ]);

        $boite = BoiteMailConfig::query()->create([
            'fournisseur' => $donnees['fournisseur'],
            'libelle' => trim($donnees['libelle']),
            'serveur' => trim($donnees['serveur']),
            'port' => (int) $donnees['port'],
            'identifiant' => trim($donnees['identifiant']),
            'mot_de_passe' => $donnees['mot_de_passe'],
            'dossier' => trim((string) ($donnees['dossier'] ?? '')) ?: 'INBOX',
            'actif' => true,
        ]);

        AuditLog::noter('courriels.boite_ajoutee', $boite, ['fournisseur' => $boite->fournisseur, 'identifiant' => $boite->identifiant]);

        return redirect()->route('courriels.boites.index')->with('succes', "Boîte « {$boite->libelle} » ajoutée.");
    }

    public function basculer(BoiteMailConfig $boite): RedirectResponse
    {
        $boite->update(['actif' => ! $boite->actif]);

        return back()->with('succes', $boite->actif ? "Boîte « {$boite->libelle} » activée." : "Boîte « {$boite->libelle} » mise en pause.");
    }

    public function destroy(BoiteMailConfig $boite): RedirectResponse
    {
        $nom = $boite->libelle;
        AuditLog::noter('courriels.boite_supprimee', $boite, ['identifiant' => $boite->identifiant]);
        $boite->delete();

        return redirect()->route('courriels.boites.index')->with('succes', "Boîte « {$nom} » supprimée.");
    }
}

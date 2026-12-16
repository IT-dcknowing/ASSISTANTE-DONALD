<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Services\DepotMemoire;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Base de connaissances / Mémoire cloisonnée dans la console Super Admin :
 * création de types de mémoire (WhatsApp, Église, Clients, Sorties, etc.)
 * et gestion des entrées par source/compte avec génération automatique de fichier .txt.
 */
class MemoireController extends Controller
{
    private function prefixeRoute(): string
    {
        return request()->routeIs('admin.*') ? 'admin.memoire' : 'memoire';
    }

    public function index(Request $request, DepotMemoire $depot): View
    {
        $categories = MemoireCategorie::query()
            ->withCount(['entrees', 'entrees as entrees_actives_count' => fn ($q) => $q->where('actif', true)])
            ->orderBy('nom')
            ->get();

        $recherche = trim((string) $request->string('q'));
        $resultats = $recherche !== '' ? $depot->rechercher($recherche, limite: 15) : collect();
        $prefixeRoute = $this->prefixeRoute();

        return view('administration::pages.memoire.index', compact('categories', 'recherche', 'resultats', 'prefixeRoute'));
    }

    public function storeCategorie(Request $request, DepotMemoire $depot): RedirectResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'icone' => ['nullable', 'string', 'max:40'],
        ]);

        $categorie = MemoireCategorie::query()->create([
            'nom' => trim($donnees['nom']),
            'slug' => $depot->genererSlugUnique($donnees['nom']),
            'description' => isset($donnees['description']) ? trim($donnees['description']) : null,
            'icone' => ($donnees['icone'] ?? null) ?: 'dossier',
        ]);

        return redirect()
            ->route($this->prefixeRoute().'.show', $categorie)
            ->with('succes', "Mémoire « {$categorie->nom} » créée.");
    }

    public function destroyCategorie(MemoireCategorie $categorie, DepotMemoire $depot): RedirectResponse
    {
        $nom = $categorie->nom;
        $depot->supprimerDossierCategorie($categorie);
        $categorie->delete();

        return redirect()
            ->route($this->prefixeRoute().'.index')
            ->with('succes', "Mémoire « {$nom} » et ses entrées supprimées.");
    }

    public function show(Request $request, MemoireCategorie $categorie): View
    {
        $sourceFiltre = trim((string) $request->string('source'));
        $sources = $categorie->entrees()
            ->whereNotNull('source')
            ->where('source', '!=', '')
            ->distinct()
            ->orderBy('source')
            ->pluck('source');

        $entrees = $categorie->entrees()
            ->when($sourceFiltre !== '', fn ($q) => $q->where('source', $sourceFiltre))
            ->latest('updated_at')
            ->get();

        $prefixeRoute = $this->prefixeRoute();

        return view('administration::pages.memoire.show', compact('categorie', 'entrees', 'sources', 'sourceFiltre', 'prefixeRoute'));
    }

    public function storeEntree(Request $request, MemoireCategorie $categorie, DepotMemoire $depot): RedirectResponse
    {
        $donnees = $request->validate([
            'source' => ['nullable', 'string', 'max:140'],
            'titre' => ['required', 'string', 'max:180'],
            'contenu' => ['nullable', 'string', 'max:200000'],
            'fichier' => ['nullable', 'file', 'mimes:txt,md,csv,json,log', 'max:2048'],
        ]);

        $contenu = trim((string) ($donnees['contenu'] ?? ''));
        if ($request->hasFile('fichier')) {
            $contenuFichier = trim((string) file_get_contents($request->file('fichier')->getRealPath()));
            $contenu = $contenu !== '' ? $contenu."\n\n".$contenuFichier : $contenuFichier;
        }

        if ($contenu === '') {
            return back()->withInput()->withErrors(['contenu' => 'Saisissez des données ou importez un fichier texte.']);
        }

        $entree = $categorie->entrees()->create([
            'identifiant' => $depot->genererIdentifiant($categorie),
            'source' => isset($donnees['source']) && trim($donnees['source']) !== '' ? trim($donnees['source']) : null,
            'titre' => trim($donnees['titre']),
            'contenu' => $contenu,
            'actif' => true,
        ]);

        $depot->synchroniserFichierTxt($entree);

        return redirect()
            ->route($this->prefixeRoute().'.show', $categorie)
            ->with('succes', "Entrée {$entree->identifiant} enregistrée (fichier texte créé).");
    }

    public function updateEntree(Request $request, MemoireCategorie $categorie, MemoireEntree $entree, DepotMemoire $depot): RedirectResponse
    {
        abort_unless($entree->categorie_id === $categorie->id, 404);

        $donnees = $request->validate([
            'source' => ['nullable', 'string', 'max:140'],
            'titre' => ['required', 'string', 'max:180'],
            'contenu' => ['required', 'string', 'max:200000'],
            'actif' => ['nullable', 'boolean'],
        ]);

        $entree->update([
            'source' => isset($donnees['source']) && trim($donnees['source']) !== '' ? trim($donnees['source']) : null,
            'titre' => trim($donnees['titre']),
            'contenu' => trim($donnees['contenu']),
            'actif' => (bool) ($donnees['actif'] ?? false),
        ]);

        $depot->synchroniserFichierTxt($entree);

        return redirect()
            ->route($this->prefixeRoute().'.show', $categorie)
            ->with('succes', "Entrée {$entree->identifiant} mise à jour.");
    }

    public function telechargerEntree(MemoireCategorie $categorie, MemoireEntree $entree, DepotMemoire $depot): StreamedResponse
    {
        abort_unless($entree->categorie_id === $categorie->id, 404);

        $chemin = $entree->fichier_txt && Storage::disk('local')->exists($entree->fichier_txt)
            ? $entree->fichier_txt
            : $depot->synchroniserFichierTxt($entree);

        return Storage::disk('local')->download($chemin, "{$entree->identifiant}.txt", [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function destroyEntree(MemoireCategorie $categorie, MemoireEntree $entree, DepotMemoire $depot): RedirectResponse
    {
        abort_unless($entree->categorie_id === $categorie->id, 404);

        $id = $entree->identifiant;
        $depot->supprimerFichierTxt($entree);
        $entree->delete();

        return redirect()
            ->route($this->prefixeRoute().'.show', $categorie)
            ->with('succes', "Entrée {$id} supprimée.");
    }
}

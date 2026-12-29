<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Services\DepotMemoire;
use Modules\Administration\Services\MemoireDeBase;
use RuntimeException;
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

    public function index(Request $request): View
    {
        return $this->page($request);
    }

    public function show(Request $request, MemoireCategorie $categorie): View
    {
        return $this->page($request, $categorie);
    }

    /**
     * Une seule page : les mémoires à gauche, leurs entrées en lignes courtes, qui s'ouvrent au clic.
     */
    private function page(Request $request, ?MemoireCategorie $categorie = null): View
    {
        $recherche = mb_substr(trim((string) $request->string('q')), 0, 100);
        $source = trim((string) $request->string('source'));

        $requete = MemoireEntree::query()->with('categorie:id,nom,slug')
            ->when($categorie, fn (Builder $q) => $q->where('categorie_id', $categorie->id))
            ->when($source !== '', fn (Builder $q) => $q->where('source', $source));
        foreach (preg_split('/\s+/u', $recherche, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
            $requete->where(fn (Builder $q) => $q->whereAny(['titre', 'contenu', 'source', 'identifiant'], 'like', '%'.addcslashes($mot, '%_\\').'%'));
        }
        if ($recherche !== '') {
            // Le nom d'abord, puis ce qui se trouve dans le texte.
            $requete->orderByRaw('case when titre like ? then 0 else 1 end', ['%'.addcslashes($recherche, '%_\\').'%']);
        }

        $categories = MemoireCategorie::query()->withCount('entrees')->orderBy('nom')->get();

        return view('administration::pages.memoire', [
            'categorie' => $categorie,
            'categories' => $categories,
            'total' => $categories->sum('entrees_count'),
            'entrees' => $requete->orderBy('titre')->paginate(50)->withQueryString(),
            'recherche' => $recherche,
            'source' => $source,
            'sources' => $categorie?->entrees()->whereNotNull('source')->where('source', '!=', '')->distinct()->orderBy('source')->pluck('source') ?? collect(),
            'prefixeRoute' => $this->prefixeRoute(),
        ]);
    }

    /**
     * Texte entier d'une entrée, demandé à l'ouverture de sa ligne.
     */
    public function entree(MemoireCategorie $categorie, MemoireEntree $entree): View
    {
        abort_unless($entree->categorie_id === $categorie->id, 404);

        return view('administration::partials.memoire-entree', ['entree' => $entree->setRelation('categorie', $categorie), 'prefixeRoute' => $this->prefixeRoute()]);
    }

    /**
     * Recharge la mémoire de base, sans toucher à ce qui a été corrigé ou supprimé.
     */
    public function chargerBase(MemoireDeBase $base): RedirectResponse
    {
        try {
            $bilan = $base->charger();
        } catch (RuntimeException $e) {
            return back()->with('alerte', $e->getMessage());
        }

        return back()->with('succes', "Mémoire de base chargée : {$bilan['creees']} entrée(s) ajoutée(s).");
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
            ->with('succes', "« {$entree->titre} » est en mémoire.");
    }

    public function updateEntree(Request $request, MemoireCategorie $categorie, MemoireEntree $entree, DepotMemoire $depot): RedirectResponse|JsonResponse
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

        // Modifiée dans la liste : la ligne se met à jour sans quitter la page.
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Modification enregistrée.', 'titre' => $entree->titre, 'extrait' => $entree->extrait(), 'actif' => $entree->actif, 'html' => $this->entree($categorie, $entree)->render()]);
        }

        return redirect()
            ->route($this->prefixeRoute().'.show', $categorie)
            ->with('succes', "« {$entree->titre} » est à jour.");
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

        $titre = $entree->titre;
        $depot->supprimerFichierTxt($entree);
        $entree->delete();

        return redirect()
            ->route($this->prefixeRoute().'.show', $categorie)
            ->with('succes', "« {$titre} » est supprimée de la mémoire.");
    }
}

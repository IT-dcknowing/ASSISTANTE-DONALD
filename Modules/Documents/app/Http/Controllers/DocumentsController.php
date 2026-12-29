<?php

namespace Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Administration\Models\DriveGoogle;
use Modules\Assistant\Services\VueFichier;
use Modules\Core\Models\AuditLog;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DossierDocuments;
use Modules\Documents\Services\Rangement;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents rangés par espace, dossier et mois d'arrivée.
 */
class DocumentsController extends Controller
{
    public function index(Request $request, Rangement $rangement): View
    {
        $rangement->nettoyer();

        $recherche = mb_substr(trim((string) $request->string('q')), 0, 100);
        $dossier = DossierDocuments::query()->find($request->integer('dossier'));
        $espace = $dossier?->espace ?? Espace::tryFrom((string) $request->string('espace'));
        $origine = isset(Document::ORIGINES[(string) $request->string('origine')]) ? (string) $request->string('origine') : null;

        $documents = Document::query()->with('dossier')
            ->when($dossier, fn ($q) => $q->where('dossier_id', $dossier->id))
            ->when(! $dossier && $espace, fn ($q) => $q->where('espace', $espace))
            ->when($origine, fn ($q) => $q->where('origine', $origine))
            ->quiCitent($recherche)
            ->orderByDesc('arrive_le')->orderByDesc('id')
            ->paginate(40)->withQueryString();

        return view('documents::pages.index', [
            'documents' => $documents,
            'parMois' => $documents->getCollection()->groupBy(fn (Document $d): string => ucfirst($d->arrive_le->translatedFormat('F Y'))),
            'recherche' => $recherche,
            'espace' => $espace,
            'dossier' => $dossier,
            'origine' => $origine,
            'dossiers' => $this->dossiers(),
            'nombres' => Document::query()->toBase()->selectRaw('espace, count(*) as nombre')->groupBy('espace')->pluck('nombre', 'espace'),
            'drives' => DriveGoogle::query()->where('actif', true)->exists(),
        ]);
    }

    public function fichier(Request $request, Document $document, VueFichier $vues): Response
    {
        return $vues->servir($request, $document->chemin, $document->nom, (string) $document->mime, $document->suspect);
    }

    /**
     * D'un glisser-déposer (réponse JSON) ou de la fenêtre « Déplacer ».
     */
    public function deplacer(Request $request, Rangement $rangement): JsonResponse|RedirectResponse
    {
        $donnees = $request->validate([
            'documents' => ['required', 'array', 'max:50'],
            'documents.*' => ['integer', 'exists:documents,id'],
            // « clients » ou « clients:12 » : l'espace, et le dossier choisi.
            'cible' => ['required', 'string', 'regex:/^[a-z-]+(:\d+)?$/'],
            'nouveau' => ['nullable', 'string', 'max:150'],
        ]);

        [$valeur, $id] = [...explode(':', $donnees['cible']), null];
        $espace = Espace::tryFrom($valeur) ?? abort(422);
        $dossier = filled($donnees['nouveau'] ?? null)
            ? $rangement->dossier($espace, $donnees['nouveau'])
            : ($id === null ? null : DossierDocuments::query()->where('espace', $espace)->findOrFail((int) $id));

        $documents = Document::query()->with('dossier')->whereKey($donnees['documents'])->get();
        $rangement->deplacer($documents, $espace, $dossier);
        $message = ($documents->count() === 1 ? 'Document rangé' : "{$documents->count()} documents rangés").' dans '.$documents->first()->emplacement().'.';

        return $request->expectsJson() ? response()->json(['ok' => true, 'message' => $message]) : back()->with('succes', $message);
    }

    public function renommer(Request $request, DossierDocuments $dossier, Rangement $rangement): RedirectResponse
    {
        $nom = trim($request->validate(['nom' => ['required', 'string', 'max:150']])['nom']);
        $avant = $dossier->nom;
        $dossier = $rangement->renommer($dossier, $nom);
        AuditLog::noter('dossier_documents.renomme', $dossier, ['avant' => $avant, 'apres' => $nom]);

        return redirect()->route('memoire.documents.index', ['dossier' => $dossier->id])->with('succes', "Le dossier s’appelle « {$nom} ».");
    }

    /**
     * Seulement un document mis de côté : les autres partent avec leur courriel, leur discussion ou leur travail.
     */
    public function supprimer(Document $document): RedirectResponse
    {
        abort_unless($document->source === Document::GARDE, 409);

        AuditLog::noter('document.supprime', $document, ['nom' => $document->nom]);
        Storage::disk('local')->delete($document->chemin);
        $document->delete();

        return back()->with('succes', "« {$document->nom} » est supprimé.");
    }

    /**
     * Dossiers qui ont des documents, par espace.
     *
     * @return array<string, list<array{id: int, nom: string, nombre: int}>>
     */
    private function dossiers(): array
    {
        return DossierDocuments::query()->has('documents')->withCount('documents')->orderBy('nom')->get()
            ->groupBy(fn (DossierDocuments $d): string => $d->espace->value)
            ->map(fn ($groupe) => $groupe->map(fn (DossierDocuments $d): array => ['id' => $d->id, 'nom' => $d->nom, 'nombre' => $d->documents_count])->values()->all())
            ->all();
    }
}

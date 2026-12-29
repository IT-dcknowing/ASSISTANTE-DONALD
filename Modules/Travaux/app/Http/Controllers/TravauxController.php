<?php

namespace Modules\Travaux\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Assistant\Services\VueFichier;
use Modules\Core\Models\AuditLog;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Jobs\ExecuterTravail;
use Modules\Travaux\Models\FichierTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Services\AnnulationTravail;
use Modules\Travaux\Services\ConduiteTravail;
use Modules\Travaux\Services\ReglagesAgent;
use Symfony\Component\HttpFoundation\Response;

class TravauxController extends Controller
{
    /** @var array<string, string> */
    public const FORMATS = [
        'word' => 'Document Word',
        'excel' => 'Classeur Excel',
        'powerpoint' => 'Présentation PowerPoint',
        'pdf' => 'PDF',
        'csv' => 'Fichier CSV',
        'graphique' => 'Graphiques (images)',
        'texte' => 'Réponse écrite seulement',
    ];

    public function index(Request $request, MoteurAgent $moteur, ReglagesAgent $reglages): View
    {
        return view('travaux::pages.index', [
            'travaux' => Travail::query()->visiblesPar($request->user())->withCount('sorties')->latest()->paginate(15),
            'disponible' => $moteur->estDisponible(),
            'rechercheWeb' => $reglages->rechercheWeb(),
            'formats' => self::FORMATS,
            'extensions' => (array) config('travaux.fichiers.extensions'),
        ]);
    }

    public function store(Request $request, MoteurAgent $moteur): RedirectResponse|JsonResponse
    {
        $donnees = $request->validate([
            'consigne' => ['required', 'string', 'min:10', 'max:20000'],
            'format' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::FORMATS))],
            'fichiers' => ['nullable', 'array', 'max:'.(int) config('travaux.fichiers.nombre_max', 10)],
            'fichiers.*' => ['file', 'extensions:'.implode(',', (array) config('travaux.fichiers.extensions')), 'max:'.(int) config('travaux.fichiers.taille_max_ko', 51200)],
        ]);

        if (! $moteur->estDisponible()) {
            $refus = 'Le mode agent n’est pas disponible : l’administrateur doit renseigner la clé Claude et activer l’agent.';

            return $request->expectsJson() ? response()->json(['ok' => false, 'message' => $refus], 409) : back()->withInput()->with('alerte', $refus);
        }

        $travail = Travail::query()->create([
            'user_id' => $request->user()?->id,
            'titre' => Str::limit(trim($donnees['consigne']), 140),
            'consigne' => trim($donnees['consigne']),
            'format' => $donnees['format'] ?? null,
        ]);

        foreach ($request->file('fichiers', []) as $fichier) {
            $nom = ConduiteTravail::nomSur($fichier->getClientOriginalName());
            $travail->fichiers()->create([
                'sens' => FichierTravail::ENTREE,
                'nom' => $nom,
                'chemin' => $fichier->storeAs($travail->dossier().'/entrees', Str::random(8).'-'.$nom, 'local'),
                'mime' => $fichier->getMimeType(),
                'taille' => (int) $fichier->getSize(),
            ]);
        }

        AuditLog::noter('travail.lance', $travail, ['fichiers' => $travail->entrees()->count()]);
        ExecuterTravail::dispatch($travail->id);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'C’est parti : un agent s’en occupe.', 'travail' => $travail->id], 201);
        }

        return redirect()->route('travaux.show', $travail)->with('succes', 'Travail confié à Donalde : suivez l’avancement ici.');
    }

    public function show(Request $request, Travail $travail): View
    {
        $this->verifierAcces($request, $travail);

        return view('travaux::pages.show', [
            'travail' => $travail->load('fichiers'),
            'formats' => self::FORMATS,
        ]);
    }

    /**
     * Avancement lu par la page (rafraîchissement automatique).
     */
    public function etat(Request $request, Travail $travail): JsonResponse
    {
        $this->verifierAcces($request, $travail);

        $journal = array_slice($travail->journal ?? [], -50);

        return response()->json([
            'statut' => $travail->statut->value,
            'libelle' => $travail->statut->libelle(),
            'fini' => $travail->statut->estFini(),
            'duree' => $travail->duree(),
            'etapes' => array_map(fn (array $etape): array => [
                'heure' => (string) ($etape['heure'] ?? ''),
                'type' => (string) ($etape['type'] ?? 'info'),
                'texte' => (string) ($etape['texte'] ?? ''),
            ], $journal),
        ]);
    }

    public function telecharger(Request $request, Travail $travail, FichierTravail $fichier, VueFichier $vues): Response
    {
        $this->verifierAcces($request, $travail);
        abort_unless($fichier->travail_id === $travail->id && Storage::disk('local')->exists($fichier->chemin), 404);

        if ($request->boolean('apercu') && ($reponse = $vues->reponse($request, $fichier->chemin, $fichier->nom, (string) $fichier->mime)) !== null) {
            return $reponse;
        }

        return Storage::disk('local')->download($fichier->chemin, $fichier->nom, [
            'Content-Type' => $fichier->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function annuler(Request $request, Travail $travail, AnnulationTravail $annulation): RedirectResponse|JsonResponse
    {
        $this->verifierAcces($request, $travail);
        $annule = $annulation->annuler($travail);

        if ($request->expectsJson()) {
            return response()->json(['ok' => $annule, 'message' => $annule ? 'L’agent est arrêté.' : 'Ce travail était déjà fini.']);
        }

        return $annule
            ? redirect()->route('travaux.show', $travail)->with('succes', 'Travail annulé.')
            : back();
    }

    public function destroy(Request $request, Travail $travail): RedirectResponse
    {
        $this->verifierAcces($request, $travail);
        abort_unless($travail->statut->estFini(), 409);

        Storage::disk('local')->deleteDirectory($travail->dossier());
        AuditLog::noter('travail.supprime', $travail, ['titre' => $travail->titre]);
        $travail->delete();

        return redirect()->route('travaux.index')->with('succes', 'Travail supprimé.');
    }

    /**
     * Un travail d'un autre compte n'existe pas pour celui-ci (404).
     */
    private function verifierAcces(Request $request, Travail $travail): void
    {
        abort_unless(Travail::query()->visiblesPar($request->user())->whereKey($travail->id)->exists(), 404);
    }
}

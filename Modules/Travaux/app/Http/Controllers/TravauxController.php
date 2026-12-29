<?php

namespace Modules\Travaux\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Jobs\ExecuterTravail;
use Modules\Travaux\Models\FichierTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Services\ConduiteTravail;
use Modules\Travaux\Services\ReglagesAgent;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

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

    public function index(MoteurAgent $moteur, ReglagesAgent $reglages): View
    {
        return view('travaux::pages.index', [
            'travaux' => Travail::query()->withCount('sorties')->latest()->paginate(15),
            'disponible' => $moteur->estDisponible(),
            'rechercheWeb' => $reglages->rechercheWeb(),
            'formats' => self::FORMATS,
            'extensions' => (array) config('travaux.fichiers.extensions'),
        ]);
    }

    public function store(Request $request, MoteurAgent $moteur): RedirectResponse
    {
        $donnees = $request->validate([
            'consigne' => ['required', 'string', 'min:10', 'max:20000'],
            'format' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::FORMATS))],
            'fichiers' => ['nullable', 'array', 'max:'.(int) config('travaux.fichiers.nombre_max', 10)],
            'fichiers.*' => ['file', 'extensions:'.implode(',', (array) config('travaux.fichiers.extensions')), 'max:'.(int) config('travaux.fichiers.taille_max_ko', 51200)],
        ]);

        if (! $moteur->estDisponible()) {
            return back()->withInput()->with('alerte', 'Le mode agent n’est pas disponible : l’administrateur doit renseigner la clé Claude et activer l’agent.');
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

        return redirect()->route('travaux.show', $travail)->with('succes', 'Travail confié à Donalde : suivez l’avancement ici.');
    }

    public function show(Travail $travail): View
    {
        return view('travaux::pages.show', [
            'travail' => $travail->load('fichiers'),
            'formats' => self::FORMATS,
        ]);
    }

    /**
     * Avancement lu par la page (rafraîchissement automatique).
     */
    public function etat(Travail $travail): JsonResponse
    {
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

    public function telecharger(Travail $travail, FichierTravail $fichier): StreamedResponse
    {
        abort_unless($fichier->travail_id === $travail->id && Storage::disk('local')->exists($fichier->chemin), 404);

        return Storage::disk('local')->download($fichier->chemin, $fichier->nom, [
            'Content-Type' => $fichier->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function annuler(Travail $travail, MoteurAgent $moteur): RedirectResponse
    {
        if ($travail->statut->estFini()) {
            return back();
        }

        if ($travail->session_id !== null) {
            try {
                $moteur->interrompre($travail->session_id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $travail->noterEtape('erreur', 'Travail annulé par l’utilisateur.');
        $travail->fill(['statut' => StatutTravail::Annule, 'fin_at' => now()])->save();
        AuditLog::noter('travail.annule', $travail);

        return redirect()->route('travaux.show', $travail)->with('succes', 'Travail annulé.');
    }

    public function destroy(Travail $travail): RedirectResponse
    {
        abort_unless($travail->statut->estFini(), 409);

        Storage::disk('local')->deleteDirectory($travail->dossier());
        AuditLog::noter('travail.supprime', $travail, ['titre' => $travail->titre]);
        $travail->delete();

        return redirect()->route('travaux.index')->with('succes', 'Travail supprimé.');
    }
}

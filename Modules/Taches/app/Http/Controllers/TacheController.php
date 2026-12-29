<?php

namespace Modules\Taches\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Http\Requests\TacheRequest;
use Modules\Taches\Models\Tache;

/**
 * Trois niveaux de lecture : la semaine (titres), le jour (résumés), la tâche (tout le détail).
 */
class TacheController extends Controller
{
    /** Listes sans date, ouvertes comme un jour. */
    private const LISTES = ['en-retard' => 'En retard', 'sans-date' => 'Sans échéance'];

    public function index(Request $request): View
    {
        $pole = Pole::tryFrom((string) $request->query('pole'));
        $vue = in_array($request->query('vue'), ['semaine', 'jour', 'ouvertes', 'faites', 'toutes'], true) ? $request->query('vue') : 'semaine';
        $debut = $this->date($request->query('semaine'))->startOfWeek();
        $fin = $debut->copy()->endOfWeek();

        $base = Tache::query()
            ->when($pole, fn ($q) => $q->where('pole', $pole))
            ->when($vue === 'jour', fn ($q) => $q->duJour())
            ->when($vue === 'ouvertes', fn ($q) => $q->ouvertes())
            // La semaine montre aussi ce qui est fait, barré, après ce qui reste.
            ->when($vue === 'semaine', fn ($q) => $q->where('statut', '!=', StatutTache::Abandonnee))
            ->when($vue === 'faites', fn ($q) => $q->where('statut', StatutTache::Faite))
            ->where(fn ($q) => $q->whereBetween('echeance_at', [$debut, $fin])->orWhereNull('echeance_at')->orWhere('echeance_at', '<', today()))
            ->parPriorite()
            ->get();

        return view('taches::pages.index', [
            'tachesParJour' => self::dansLaJournee($base->filter(fn (Tache $t): bool => $t->echeance_at?->between($debut, $fin) ?? false))
                ->groupBy(fn (Tache $t): string => $t->echeance_at->toDateString()),
            'enRetard' => $base->filter->estEnRetard()->sortBy('echeance_at'),
            'sansDate' => $base->filter(fn (Tache $t): bool => $t->echeance_at === null && ($vue !== 'semaine' || $t->statut->estOuverte())),
            'pole' => $pole,
            'vue' => $vue,
            'debut' => $debut,
            'fin' => $fin,
        ]);
    }

    /**
     * Toutes les tâches d'un jour, en résumé. « en-retard » et « sans-date » s'ouvrent de la même façon.
     */
    public function jour(Request $request, string $jour): View
    {
        $pole = Pole::tryFrom((string) $request->query('pole'));
        $date = isset(self::LISTES[$jour]) ? null : $this->date($jour);

        $taches = Tache::query()
            ->when($pole, fn ($q) => $q->where('pole', $pole))
            ->when($date, fn ($q) => $q->where('statut', '!=', StatutTache::Abandonnee)->whereBetween('echeance_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()]))
            ->when($jour === 'en-retard', fn ($q) => $q->ouvertes()->where('echeance_at', '<', today()))
            ->when($jour === 'sans-date', fn ($q) => $q->ouvertes()->whereNull('echeance_at'))
            ->parPriorite()
            ->get();

        return view('taches::pages.jour', [
            'titre' => $date === null ? self::LISTES[$jour] : ucfirst($date->translatedFormat('l j F')),
            'date' => $date,
            'pole' => $pole,
            'ouvertes' => ($date ? self::dansLaJournee($taches) : ($jour === 'en-retard' ? $taches->sortBy('echeance_at') : $taches))->filter(fn (Tache $t): bool => $t->statut->estOuverte())->values(),
            'faites' => $taches->filter(fn (Tache $t): bool => $t->statut === StatutTache::Faite)->values(),
            // Les créneaux posés pour une tâche se lisent dans sa fiche.
            'evenements' => $date === null ? collect() : Evenement::query()->whereNull('tache_id')->when($pole, fn ($q) => $q->where('pole', $pole))
                ->entre($date->copy()->startOfDay(), $date->copy()->endOfDay())->get(),
        ]);
    }

    public function show(Tache $tache): View
    {
        return view('taches::pages.show', [
            'tache' => $tache,
            'creneaux' => Evenement::query()->where('tache_id', $tache->id)->orderBy('debut_at')->get(),
        ]);
    }

    public function store(TacheRequest $request): RedirectResponse
    {
        $tache = Tache::query()->create($request->validated());
        AuditLog::noter('tache.creee', $tache, ['titre' => $tache->titre]);

        return back()->with('succes', 'Tâche ajoutée.');
    }

    public function edit(Tache $tache): View
    {
        return view('taches::pages.edit', compact('tache'));
    }

    public function update(TacheRequest $request, Tache $tache): RedirectResponse
    {
        $tache->update($request->validated());
        AuditLog::noter('tache.modifiee', $tache);

        return redirect()->route('taches.show', $tache)->with('succes', 'Tâche mise à jour.');
    }

    public function basculer(Request $request, Tache $tache): RedirectResponse|JsonResponse
    {
        if ($tache->statut === StatutTache::Faite) {
            $tache->update(['statut' => StatutTache::AFaire, 'terminee_at' => null]);
        } else {
            $tache->marquerFaite();
        }
        AuditLog::noter('tache.basculee', $tache, ['statut' => $tache->statut->value]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $tache->statut === StatutTache::Faite ? 'Tâche faite.' : 'Tâche rouverte.']);
        }

        return back();
    }

    public function reporter(Request $request, Tache $tache): RedirectResponse
    {
        $donnees = $request->validate(['echeance_at' => ['nullable', 'date'], 'jours' => ['nullable', 'integer', 'between:1,60']]);
        $nouvelle = isset($donnees['echeance_at'])
            ? Carbon::parse($donnees['echeance_at'])
            : $this->plusTard($tache, (int) ($donnees['jours'] ?? 1));

        $tache->reporter($nouvelle);
        AuditLog::noter('tache.reportee', $tache, ['echeance' => $nouvelle->toDateTimeString()]);

        return back()->with('succes', 'Reportée au '.$tache->quand().'.');
    }

    public function destroy(Request $request, Tache $tache): RedirectResponse
    {
        $tache->delete();
        AuditLog::noter('tache.supprimee', $tache);

        // Sa fiche n'existe plus : retour au jour où elle figurait.
        $fiches = [route('taches.show', $tache), route('taches.edit', $tache)];

        return (in_array(strtok(url()->previous(), '?'), $fiches, true) ? redirect()->to($tache->lienDuJour()) : back())->with('succes', 'Tâche retirée.');
    }

    /**
     * Même heure, quelques jours plus tard. Un retard se reporte à partir d'aujourd'hui, jamais dans le passé.
     */
    private function plusTard(Tache $tache, int $jours): Carbon
    {
        $depart = $tache->echeance_at?->copy() ?? today()->setTime(17, 0);
        if ($depart->lt(today())) {
            $depart->setDateFrom(today());
        }

        return $depart->addDays($jours);
    }

    /**
     * Ordre d'une journée : ce qui reste avant ce qui est fait, puis l'heure.
     *
     * @param  Collection<int, Tache>  $taches
     * @return Collection<int, Tache>
     */
    private static function dansLaJournee(Collection $taches): Collection
    {
        return $taches->sortBy(fn (Tache $t): array => [
            $t->statut->estOuverte() ? 0 : 1, $t->aUneHeure() ? $t->echeance_at->format('H:i') : '', $t->priorite->value,
        ]);
    }

    /**
     * Une date illisible dans l'adresse ramène à aujourd'hui.
     */
    private function date(mixed $texte): Carbon
    {
        return is_string($texte) && Carbon::canBeCreatedFromFormat($texte, 'Y-m-d') ? Carbon::createFromFormat('Y-m-d', $texte)->startOfDay() : today();
    }
}

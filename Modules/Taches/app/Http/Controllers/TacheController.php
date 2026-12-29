<?php

namespace Modules\Taches\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Http\Requests\TacheRequest;
use Modules\Taches\Models\Tache;

class TacheController extends Controller
{
    public function index(Request $request): View
    {
        $pole = Pole::tryFrom((string) $request->query('pole'));
        $vue = in_array($request->query('vue'), ['semaine', 'jour', 'ouvertes', 'faites', 'toutes'], true) ? $request->query('vue') : 'semaine';
        $debut = Carbon::parse($request->query('semaine', now()->toDateString()))->startOfWeek();
        $fin = $debut->copy()->endOfWeek();

        $base = Tache::query()
            ->when($pole, fn ($q) => $q->where('pole', $pole))
            ->when($vue === 'jour', fn ($q) => $q->duJour())
            ->when($vue === 'ouvertes' || $vue === 'semaine', fn ($q) => $q->ouvertes())
            ->when($vue === 'faites', fn ($q) => $q->where('statut', StatutTache::Faite))
            ->parPriorite()
            ->get();

        $tachesParJour = $base
            ->filter(fn (Tache $t) => $t->echeance_at && $t->echeance_at->between($debut, $fin))
            ->groupBy(fn (Tache $t) => $t->echeance_at->toDateString());

        $enRetard = $base->filter(fn (Tache $t) => $t->statut !== StatutTache::Faite && $t->echeance_at && $t->echeance_at->lt($debut));
        $sansDate = $base->filter(fn (Tache $t) => ! $t->echeance_at);

        return view('taches::pages.index', compact('tachesParJour', 'enRetard', 'sansDate', 'pole', 'vue', 'debut', 'fin'));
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

        return redirect()->route('taches.index')->with('succes', 'Tâche mise à jour.');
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
        $donnees = $request->validate(['echeance_at' => ['nullable', 'date']]);
        $nouvelle = isset($donnees['echeance_at'])
            ? Carbon::parse($donnees['echeance_at'])
            : ($tache->echeance_at ?? now())->copy()->addDay();

        $tache->reporter($nouvelle);
        AuditLog::noter('tache.reportee', $tache, ['echeance' => $nouvelle->toDateTimeString()]);

        return back()->with('succes', 'Reportée au '.$nouvelle->translatedFormat('l j F à H\hi').'.');
    }

    public function destroy(Tache $tache): RedirectResponse
    {
        $tache->delete();
        AuditLog::noter('tache.supprimee', $tache);

        return back()->with('succes', 'Tâche retirée.');
    }
}

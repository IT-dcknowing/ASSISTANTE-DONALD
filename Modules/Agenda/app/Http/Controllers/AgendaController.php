<?php

namespace Modules\Agenda\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;

class AgendaController extends Controller
{
    public function index(Request $request): View
    {
        $pole = Pole::tryFrom((string) $request->query('pole'));
        $debut = $this->date($request->query('semaine'))->startOfWeek();
        $fin = $debut->copy()->endOfWeek();

        $semaine = Evenement::query()->entre($debut, $fin)
            ->when($pole, fn ($q) => $q->where('pole', $pole))
            ->get();
        // Un rendez-vous de plusieurs jours figure sur chacun d'eux.
        $evenements = collect(range(0, 6))->mapWithKeys(function (int $rang) use ($debut, $semaine): array {
            $jour = $debut->copy()->addDays($rang);

            return [$jour->toDateString() => $semaine->filter->occupe($jour)->values()];
        });

        return view('agenda::pages.index', compact('evenements', 'pole', 'debut', 'fin'));
    }

    public function jour(Request $request, string $jour): View
    {
        $pole = Pole::tryFrom((string) $request->query('pole'));
        $date = $this->date($jour);

        return view('agenda::pages.jour', [
            'date' => $date,
            'pole' => $pole,
            'evenements' => Evenement::query()->entre($date->copy()->startOfDay(), $date->copy()->endOfDay())
                ->when($pole, fn ($q) => $q->where('pole', $pole))->get()->filter->occupe($date)->values(),
        ]);
    }

    public function show(Evenement $evenement): View
    {
        return view('agenda::pages.show', compact('evenement'));
    }

    public function store(Request $request): RedirectResponse
    {
        $evenement = Evenement::query()->create($this->valider($request));
        AuditLog::noter('evenement.cree', $evenement, ['titre' => $evenement->titre]);

        $conflits = Evenement::conflitsProteges($evenement->debut_at, $evenement->finEffective(), $evenement->id);

        return back()->with(
            $conflits->isEmpty() ? 'succes' : 'alerte',
            $conflits->isEmpty() ? 'Événement ajouté.' : 'Ajouté, mais il empiète sur un créneau protégé : '.$conflits->pluck('titre')->join(', ').'.'
        );
    }

    public function update(Request $request, Evenement $evenement): RedirectResponse
    {
        $evenement->fill($this->valider($request));
        // Déplacé à la main : le plan du jour automatique ne doit plus y toucher.
        if ($evenement->source === Evenement::SOURCE_PLAN) {
            $evenement->source = 'donalde';
        }
        $evenement->save();
        AuditLog::noter('evenement.modifie', $evenement);

        return redirect()->route('agenda.show', $evenement)->with('succes', 'Événement mis à jour.');
    }

    public function destroy(Evenement $evenement): RedirectResponse
    {
        $evenement->delete();
        AuditLog::noter('evenement.supprime', $evenement);

        // Sa fiche n'existe plus : retour au jour où il figurait.
        $depuisLaFiche = strtok(url()->previous(), '?') === route('agenda.show', $evenement);

        return ($depuisLaFiche ? redirect()->route('agenda.jour', $evenement->debut_at->toDateString()) : back())->with('succes', 'Événement retiré.');
    }

    /**
     * Une date illisible dans l'adresse ramène à aujourd'hui.
     */
    private function date(mixed $texte): Carbon
    {
        return is_string($texte) && Carbon::canBeCreatedFromFormat($texte, 'Y-m-d') ? Carbon::createFromFormat('Y-m-d', $texte)->startOfDay() : today();
    }

    /**
     * @return array<string, mixed>
     */
    private function valider(Request $request): array
    {
        $donnees = $request->validate([
            'titre' => ['required', 'string', 'max:255'],
            'pole' => ['required', Rule::enum(Pole::class)],
            'debut_at' => ['required', 'date'],
            'fin_at' => ['nullable', 'date', 'after_or_equal:debut_at'],
            'lieu' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'creneau_protege' => ['sometimes', 'boolean'],
        ], [], ['debut_at' => 'début', 'fin_at' => 'fin', 'pole' => 'pôle']);

        $donnees['creneau_protege'] = $request->boolean('creneau_protege');

        return $donnees;
    }
}

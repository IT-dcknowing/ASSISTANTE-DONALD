<?php

namespace Modules\Travaux\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Travaux\Enums\StatutRecherche;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Jobs\MenerRecherche;
use Modules\Travaux\Models\Recherche;
use Modules\Travaux\Models\RechercheReguliere;
use Modules\Travaux\Services\VeilleWeb;

class RecherchesController extends Controller
{
    public function index(Request $request, VeilleWeb $veille): View
    {
        return view('travaux::pages.recherches.index', [
            'recherches' => Recherche::query()->visiblesPar($request->user())->latest('id')->paginate(15),
            'regulieres' => RechercheReguliere::query()->visiblesPar($request->user())->orderByDesc('actif')->latest('id')->limit(30)->get(),
            'types' => collect(TypeRecherche::cases())->mapWithKeys(fn (TypeRecherche $t): array => [$t->value => $t->libelle()])->all(),
            'refus' => $veille->empechement(),
            'depense' => Recherche::dollars(Recherche::depenseDuMois()),
            'plafond' => Recherche::dollars(VeilleWeb::plafondMois()),
        ]);
    }

    public function store(Request $request, VeilleWeb $veille): RedirectResponse
    {
        $donnees = $request->validate([
            'question' => ['required', 'string', 'min:5', 'max:1000'],
            'type' => ['required', Rule::enum(TypeRecherche::class)],
        ]);
        if (($refus = $veille->empechement()) !== null) {
            return back()->withInput()->with('alerte', $refus);
        }

        $recherche = Recherche::query()->create($donnees + [
            'user_id' => $request->user()->id,
            'depuis' => $donnees['type'] === TypeRecherche::Fiscal->value ? now()->subDays(90) : null,
        ]);
        MenerRecherche::dispatch($recherche->id);

        return redirect()->route('travaux.recherches.show', $recherche)->with('succes', 'C’est parti : comptez une à trois minutes.');
    }

    public function show(Request $request, Recherche $recherche): View
    {
        $this->verifierAcces($request, $recherche);
        if ($recherche->vue_le === null && in_array($recherche->statut, [StatutRecherche::Terminee, StatutRecherche::Echec], true)) {
            $recherche->update(['vue_le' => now()]);
        }

        return view('travaux::pages.recherches.show', ['recherche' => $recherche]);
    }

    public function garder(Request $request, Recherche $recherche, VeilleWeb $veille): RedirectResponse
    {
        $this->verifierAcces($request, $recherche);
        $numero = (int) $request->validate(['numero' => ['required', 'integer', 'min:1']])['numero'];
        $gardees = $veille->garder($recherche, [$numero], 'utilisateur');

        return $gardees === [] ? back()->with('alerte', 'Élément introuvable.') : back()->with('succes', "« {$gardees[0]->titre} » est dans la mémoire « {$gardees[0]->categorie->nom} ».");
    }

    public function basculer(Request $request, RechercheReguliere $reguliere): RedirectResponse
    {
        abort_unless(RechercheReguliere::query()->visiblesPar($request->user())->whereKey($reguliere->id)->exists(), 404);
        $actif = ! $reguliere->actif;
        $reguliere->update(['actif' => $actif, 'prochaine_le' => $actif ? $reguliere->apres(now()) : null]);
        AuditLog::noter($actif ? 'recherche.reprise' : 'recherche.arretee', $reguliere);

        return back()->with('succes', $actif ? 'La recherche reprend, '.$reguliere->rythme().'.' : 'La recherche est arrêtée.');
    }

    private function verifierAcces(Request $request, Recherche $recherche): void
    {
        abort_unless(Recherche::query()->visiblesPar($request->user())->whereKey($recherche->id)->exists(), 404);
    }
}

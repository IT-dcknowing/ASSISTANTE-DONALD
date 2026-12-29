<?php

namespace Modules\Courriels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\EffacerCompte;

/**
 * Supprimer une boîte avec tout ce que Donalde en garde : l'écran montre
 * d'abord ce qui partira, puis demande de recopier l'adresse.
 */
class EffacementController extends Controller
{
    public function confirmer(BoiteMailConfig $boite, EffacerCompte $effacement): View
    {
        return view('courriels::pages.effacer', [
            'boite' => $boite,
            'apercu' => $effacement->apercu($boite->identifiant),
            'retour' => $this->retour(),
        ]);
    }

    public function destroy(Request $request, BoiteMailConfig $boite, EffacerCompte $effacement): RedirectResponse
    {
        $request->validate(
            ['adresse' => ['required', 'string', fn (string $champ, mixed $valeur, callable $echec) => mb_strtolower(trim((string) $valeur)) === mb_strtolower($boite->identifiant) ?: $echec('Recopiez exactement l’adresse de la boîte.')]],
        );

        set_time_limit(300);
        $restes = $effacement->effacer($boite->identifiant, $request->boolean('avec_suites'), $request->user()->id);

        $reponse = redirect($this->retour())->with('succes', "« {$boite->identifiant} » et tout ce que j’en gardais sont effacés.");

        return $restes === [] ? $reponse : $reponse->with('alerte', implode(' ', $restes));
    }

    private function retour(): string
    {
        return Gate::allows('gerer-boites-mail') ? route('courriels.boites.index') : route('core.mes-connexions');
    }
}

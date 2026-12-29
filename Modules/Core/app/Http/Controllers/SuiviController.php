<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Core\Services\Suivi;

/**
 * Écran « À suivre » : tout ce qui attend le propriétaire, avec la prochaine
 * étape proposée par Donalde.
 */
class SuiviController extends Controller
{
    public function index(Suivi $suivi): View
    {
        $tous = $suivi->points(avecReportes: true);

        return view('core::pages.suivi', [
            'points' => $tous->whereNull('reporteAu')->groupBy('domaine'),
            'total' => $tous->whereNull('reporteAu')->count(),
            'reportes' => $tous->whereNotNull('reporteAu')->sortBy('reporteAu')->values(),
        ]);
    }

    public function agir(Request $request, Suivi $suivi): RedirectResponse
    {
        $donnees = $request->validate(['point' => ['required', 'string', 'max:150'], 'action' => ['required', 'string', 'max:60']]);
        $reponse = $suivi->agir($donnees['point'], $donnees['action']);

        $retour = $reponse['ok'] && ($reponse['resultat']['ouvrir'] ?? false) && $reponse['lien'] !== null ? redirect()->to($reponse['lien']) : back();

        return $retour->with($reponse['ok'] ? 'succes' : 'alerte', $reponse['message']);
    }

    public function reporter(Request $request, Suivi $suivi): RedirectResponse
    {
        $donnees = $request->validate(['point' => ['required', 'string', 'max:150'], 'jours' => ['required', Rule::in(['0', '1', '3', '7'])]]);

        if ($suivi->trouver($donnees['point']) === null) {
            return back()->with('alerte', 'Ce point est déjà réglé.');
        }

        $quand = today()->addDays((int) $donnees['jours'])->setTime(8, 0);
        $suivi->reporter($donnees['point'], $quand);

        return back()->with('succes', $quand->isPast() ? 'Le point est de retour dans la liste.' : 'Je vous en reparle '.$quand->translatedFormat('l j F').'.');
    }

    public function ecarter(Request $request, Suivi $suivi): RedirectResponse
    {
        $donnees = $request->validate(['point' => ['required', 'string', 'max:150']]);

        if ($suivi->trouver($donnees['point']) !== null) {
            $suivi->ecarter($donnees['point']);
        }

        return back()->with('succes', 'C’est noté : je n’en parle plus.');
    }
}

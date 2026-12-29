<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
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

    public function agir(Request $request, Suivi $suivi): RedirectResponse|JsonResponse
    {
        $donnees = $request->validate(['point' => ['required', 'string', 'max:150'], 'action' => ['required', 'string', 'max:60']]);
        $reponse = $suivi->agir($donnees['point'], $donnees['action']);

        // Depuis le volet de la discussion : la page ne change pas, le lien est proposé.
        if ($request->expectsJson()) {
            return $this->dire($request, $reponse['ok'], $reponse['message'], $reponse['lien']);
        }

        $retour = $reponse['ok'] && ($reponse['resultat']['ouvrir'] ?? false) && $reponse['lien'] !== null ? redirect()->to($reponse['lien']) : back();

        return $retour->with($reponse['ok'] ? 'succes' : 'alerte', $reponse['message']);
    }

    public function reporter(Request $request, Suivi $suivi): RedirectResponse|JsonResponse
    {
        $donnees = $request->validate(['point' => ['required', 'string', 'max:150'], 'jours' => ['required', Rule::in(['0', '1', '3', '7'])]]);

        if ($suivi->trouver($donnees['point']) === null) {
            return $this->dire($request, false, 'Ce point est déjà réglé.');
        }

        $quand = today()->addDays((int) $donnees['jours'])->setTime(8, 0);
        $suivi->reporter($donnees['point'], $quand);

        return $this->dire($request, true, $quand->isPast() ? 'Le point est de retour dans la liste.' : 'Je vous en reparle '.$quand->translatedFormat('l j F').'.');
    }

    public function ecarter(Request $request, Suivi $suivi): RedirectResponse|JsonResponse
    {
        $donnees = $request->validate(['point' => ['required', 'string', 'max:150']]);

        if ($suivi->trouver($donnees['point']) !== null) {
            $suivi->ecarter($donnees['point']);
        }

        return $this->dire($request, true, 'C’est noté : je n’en parle plus.');
    }

    private function dire(Request $request, bool $ok, string $message, ?string $lien = null): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(compact('ok', 'message', 'lien'))
            : back()->with($ok ? 'succes' : 'alerte', $message);
    }
}

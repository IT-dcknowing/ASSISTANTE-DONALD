<?php

namespace Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Core\Enums\Role;
use Modules\Integrations\Exceptions\RemplissageImpossible;
use Modules\Integrations\Models\Remplissage;
use Modules\Integrations\Services\RemplissageFichiers;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Compte rendu d'un fichier rempli sur ordre, avec la copie d'avant.
 */
class RemplissagesController extends Controller
{
    public function index(Request $request): View
    {
        return view('integrations::pages.remplissages.index', ['remplissages' => Remplissage::query()->visiblesPar($request->user())->where('statut', '!=', 'propose')->latest('id')->paginate(20)]);
    }

    public function show(Request $request, Remplissage $remplissage): View
    {
        $this->verifierAcces($request, $remplissage);

        return view('integrations::pages.remplissages.show', [
            'remplissage' => $remplissage,
            'annulable' => $remplissage->chezGoogle() && $remplissage->statut === 'fait' && $request->user()->role === Role::Proprietaire,
        ]);
    }

    public function telecharger(Request $request, Remplissage $remplissage, string $version): StreamedResponse
    {
        $this->verifierAcces($request, $remplissage);
        $chemin = $version === 'avant' ? $remplissage->copie : $remplissage->resultat;
        abort_if($chemin === null || ! Storage::disk('local')->exists($chemin), 404);

        return Storage::disk('local')->download($chemin, pathinfo($remplissage->nom, PATHINFO_FILENAME).($version === 'avant' ? ' (avant)' : ' (rempli)').'.'.pathinfo($chemin, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function annuler(Request $request, Remplissage $remplissage, RemplissageFichiers $service): RedirectResponse
    {
        $this->verifierAcces($request, $remplissage);
        abort_unless($request->user()->role === Role::Proprietaire, 403);
        try {
            ['gardees' => $gardees] = $service->annuler($remplissage, 'utilisateur');
        } catch (RemplissageImpossible $exception) {
            return back()->with('alerte', $exception->getMessage());
        }

        return back()->with('succes', 'Le fichier est remis comme avant.'.($gardees !== [] ? ' Cases changées depuis, laissées telles quelles : '.implode(', ', $gardees).'.' : ''));
    }

    private function verifierAcces(Request $request, Remplissage $remplissage): void
    {
        abort_unless(Remplissage::query()->visiblesPar($request->user())->whereKey($remplissage->id)->exists(), 404);
    }
}

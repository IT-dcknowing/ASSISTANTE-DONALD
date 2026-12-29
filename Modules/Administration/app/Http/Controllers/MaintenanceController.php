<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Administration\Services\RemiseANeuf;
use RuntimeException;

/**
 * Remise à neuf depuis la console : montre ce qui partira, puis n'efface
 * qu'avec le mot VIDER et la confirmation que la base est sauvegardée.
 */
class MaintenanceController extends Controller
{
    public function index(RemiseANeuf $remise): View
    {
        return view('administration::pages.maintenance', [
            'apercu' => $remise->apercu(),
            'adresses' => $remise->adresses(),
            'gardees' => array_diff_key(RemiseANeuf::GARDEES, ['migrations' => true]),
        ]);
    }

    public function vider(Request $request, RemiseANeuf $remise): RedirectResponse
    {
        $donnees = $request->validate([
            'confirmation' => ['required', Rule::in([RemiseANeuf::MOT_DE_CONFIRMATION])],
            'sauvegarde' => ['accepted'],
            'essais' => ['nullable', 'array'],
            'essais.*' => ['string', Rule::in($remise->adresses())],
            'noms' => ['nullable', 'string', 'max:200'],
            'garder_memoire' => ['nullable', 'boolean'],
        ], [
            'confirmation.in' => 'Saisissez exactement VIDER en majuscules pour confirmer la remise à neuf.',
            'sauvegarde.accepted' => 'Sauvegardez d’abord la base, puis cochez cette case.',
        ]);

        $essais = array_values($donnees['essais'] ?? []);
        $noms = array_filter(array_map(trim(...), explode(',', (string) ($donnees['noms'] ?? ''))));

        try {
            $bilan = $remise->executer($essais, (bool) ($donnees['garder_memoire'] ?? false), $request->user()->id, $request->session()->getId());
        } catch (RuntimeException $e) {
            return back()->with('alerte', $e->getMessage());
        }

        return redirect()->route('admin.maintenance.index')
            ->with('succes', "Donalde est remise à neuf : {$bilan['supprimees']} ligne(s) effacée(s), {$bilan['memoire']['creees']} entrée(s) de mémoire de base rechargée(s).")
            ->with('remise', [
                'restes' => $bilan['restes'],
                'cherche' => $essais !== [] || $noms !== [],
                'trouves' => rescue(fn (): array => $remise->chercher([...$essais, ...$noms])),
            ]);
    }
}

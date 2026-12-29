<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;

/**
 * Journal d'audit complet, filtrable, avec contrôle d'intégrité du chaînage.
 */
class JournalController extends Controller
{
    public function index(Request $request): View
    {
        $filtre = (string) $request->query('famille', '');

        return view('administration::pages.journal', [
            'filtre' => $filtre,
            'familles' => ['' => 'Tout', 'securite' => 'Sécurité', 'administration' => 'Administration', 'finances' => 'Finances', 'donalde' => 'Actions de Donalde'],
            'entrees' => AuditLog::query()
                ->with('utilisateur:id,name')
                ->when($filtre === 'donalde', fn ($q) => $q->where('acteur', 'donalde'))
                ->when($filtre !== '' && $filtre !== 'donalde', fn ($q) => $q->where('action', 'like', $filtre.'.%'))
                ->latest('id')
                ->paginate(30)
                ->withQueryString(),
        ]);
    }

    public function verifier(): RedirectResponse
    {
        $rupture = AuditLog::premiereRupture();
        AuditLog::noter('administration.journal_verifie', details: ['integre' => $rupture === null]);

        return $rupture === null
            ? back()->with('succes', 'Journal intègre : aucune entrée n’a été modifiée ou supprimée.')
            : back()->with('alerte', "Journal altéré : la chaîne est rompue à l’entrée n° {$rupture}.");
    }
}

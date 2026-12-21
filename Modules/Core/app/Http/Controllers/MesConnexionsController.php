<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
use Modules\Administration\Models\DriveGoogle;
use Modules\Courriels\Models\BoiteMailConfig;

/**
 * Page ultra-simple côté Administrateur (Propriétaire) :
 * cliquer uniquement sur des boutons pour connecter Google Drive, Gmail et Google Agenda.
 */
class MesConnexionsController extends Controller
{
    public function __invoke(): View
    {
        $drives = DriveGoogle::query()->where('actif', true)->orderBy('id')->get();
        $boitesGoogle = BoiteMailConfig::query()->where('fournisseur', 'google')->where('actif', true)->orderBy('id')->get();
        $boitesDck = BoiteMailConfig::query()->where('fournisseur', '!=', 'google')->where('actif', true)->orderBy('id')->get();
        $agendaConnecte = filled(config('agenda.google.refresh_token'));
        $agendaSecondaire = filled(config('agenda.google.refresh_token_2'));

        return view('core::pages.mes-connexions', compact('drives', 'boitesGoogle', 'boitesDck', 'agendaConnecte', 'agendaSecondaire'));
    }
}

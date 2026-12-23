<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\ClientImap;
use Throwable;

/**
 * Page ultra-simple côté Administrateur (Propriétaire) :
 * cliquer uniquement sur des boutons pour connecter Google Drive, Gmail, Google Agenda
 * et saisir le mot de passe des boîtes DC-KNOWING préparées par le Super Admin.
 */
class MesConnexionsController extends Controller
{
    public function index(): View
    {
        $drives = DriveGoogle::query()->where('actif', true)->orderBy('id')->get();
        $boitesGoogle = BoiteMailConfig::query()->where('fournisseur', 'google')->where('actif', true)->orderBy('id')->get();
        $boitesDck = BoiteMailConfig::query()->where('fournisseur', '!=', 'google')->orderBy('id')->get();
        $agendaConnecte = filled(config('agenda.google.refresh_token'));
        $agendaSecondaire = filled(config('agenda.google.refresh_token_2'));

        return view('core::pages.mes-connexions', compact('drives', 'boitesGoogle', 'boitesDck', 'agendaConnecte', 'agendaSecondaire'));
    }

    public function sauverMotDePasseDck(Request $request, BoiteMailConfig $boite, ClientImap $imap): RedirectResponse
    {
        abort_if($boite->fournisseur === 'google', 403);

        $donnees = $request->validate([
            'mot_de_passe' => ['required', 'string', 'max:255'],
        ]);

        $boite->update([
            'mot_de_passe' => $donnees['mot_de_passe'],
            'actif' => true,
            'derniere_erreur' => null,
        ]);

        AuditLog::noter('courriels.boite_mot_de_passe_mis_a_jour', $boite, ['identifiant' => $boite->identifiant]);

        try {
            $imap->listerDossiers(
                hote: (string) $boite->hote,
                port: (int) ($boite->port ?: 993),
                identifiant: (string) $boite->identifiant,
                secret: $donnees['mot_de_passe'],
            );

            return back()->with('succes', "Boîte « {$boite->identifiant} » connectée avec succès.");
        } catch (Throwable $e) {
            $boite->update(['derniere_erreur' => $e->getMessage()]);

            return back()->with('alerte', "Mot de passe enregistré pour « {$boite->identifiant} », mais le serveur mail a répondu : {$e->getMessage()}");
        }
    }

    public function delier(string $type, string $id): RedirectResponse
    {
        match ($type) {
            'drive' => DriveGoogle::query()->findOrFail($id)->delete(),
            'boite' => BoiteMailConfig::query()->where('fournisseur', 'google')->findOrFail($id)->delete(),
            'boite-dck' => BoiteMailConfig::query()->where('fournisseur', '!=', 'google')->findOrFail($id)->update([
                'mot_de_passe' => null,
                'actif' => false,
                'derniere_erreur' => null,
            ]),
            'agenda' => Setting::ecrire(
                $id === '2' ? 'agenda.google.refresh_token_2' : 'agenda.google.refresh_token',
                null,
                chiffre: true,
            ),
            default => abort(404),
        };

        AuditLog::noter('connexion.deliee', null, ['type' => $type, 'id' => $id]);

        return back()->with('succes', 'Connexion déliée.');
    }
}

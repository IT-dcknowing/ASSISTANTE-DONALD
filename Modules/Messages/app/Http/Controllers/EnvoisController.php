<?php

namespace Modules\Messages\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Modules\Messages\Services\Expedition;

/**
 * Page « Envois » : e-mails, SMS et WhatsApp préparés par Donalde, à valider, envoyés ou refusés,
 * et activité récente de Donalde.
 */
class EnvoisController extends Controller
{
    /**
     * Onglets : clé => statuts affichés.
     *
     * @var array<string, list<StatutEnvoi>>
     */
    private const ONGLETS = [
        'a-valider' => [StatutEnvoi::AValider, StatutEnvoi::Valide, StatutEnvoi::EnCours, StatutEnvoi::Echec],
        'envoyes' => [StatutEnvoi::Envoye],
        'refuses' => [StatutEnvoi::Refuse],
    ];

    public function index(Request $request, Expedition $expedition): View
    {
        $onglet = array_key_exists((string) $request->query('onglet'), self::ONGLETS) ? (string) $request->query('onglet') : 'a-valider';

        $envois = Envoi::query()
            ->whereIn('statut', array_map(fn (StatutEnvoi $s): string => $s->value, self::ONGLETS[$onglet]))
            ->with('validePar:id,name')
            ->latest()
            ->limit(100)
            ->get();

        return view('messages::pages.index', [
            'onglet' => $onglet,
            'envois' => $envois,
            'aValider' => Envoi::query()->where('statut', StatutEnvoi::AValider->value)->count(),
            'prets' => array_map($expedition->estConfiguree(...), array_combine($canaux = array_keys(Expedition::LIBELLES), $canaux)),
            'activite' => AuditLog::query()->depuisRemiseANeuf()->where('acteur', 'donalde')->latest('id')->limit(30)->get(),
        ]);
    }

    public function valider(Request $request, Envoi $envoi, Expedition $expedition): RedirectResponse
    {
        if (! $envoi->estModifiable()) {
            return back()->with('alerte', 'Ce message a déjà été traité.');
        }

        $parMail = $envoi->canal === 'mail';
        $donnees = $request->validate([
            'destinataire_nom' => ['nullable', 'string', 'max:255'],
            'destinataire_adresse' => $parMail ? ['required', 'email', 'max:255'] : ['required', 'regex:/^\d{8,15}$/'],
            'objet' => $parMail ? ['required', 'string', 'max:255'] : ['exclude'],
            'corps' => ['required', 'string', 'max:20000'],
        ]);

        $envoi->fill($donnees);
        if ($envoi->isDirty()) {
            $envoi->save();
            AuditLog::noter('envoi.modifie', $envoi, ['champs' => array_keys($envoi->getChanges())]);
        }

        $resultat = $expedition->valider($envoi, $request->user());

        return redirect()->route('messages.index', ['onglet' => $resultat['envoye'] ? 'envoyes' : 'a-valider'])
            ->with($resultat['envoye'] ? 'succes' : 'alerte', $resultat['message']);
    }

    public function refuser(Envoi $envoi): RedirectResponse
    {
        $refuse = Envoi::query()
            ->whereKey($envoi->id)
            ->whereIn('statut', [StatutEnvoi::AValider->value, StatutEnvoi::Valide->value, StatutEnvoi::Echec->value])
            ->update(['statut' => StatutEnvoi::Refuse->value, 'updated_at' => now()]);

        if ($refuse !== 1) {
            return back()->with('alerte', 'Ce message a déjà été traité.');
        }

        AuditLog::noter('envoi.refuse', $envoi);

        return back()->with('succes', 'Message refusé : il ne sera pas envoyé.');
    }
}

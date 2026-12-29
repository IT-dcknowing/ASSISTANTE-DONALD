<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Support\Panneaux;

class ReglagesController extends Controller
{
    /**
     * Réglages modifiables, avec leur valeur par défaut.
     *
     * @return array<string, array{libelle: string, defaut: string, type: string, aide?: string}>
     */
    public static function definitions(): array
    {
        return [
            'rituels.briefing' => ['libelle' => 'Briefing du matin', 'defaut' => '07:00', 'type' => 'time'],
            'rituels.relance_debut' => ['libelle' => 'Première relance', 'defaut' => '09:00', 'type' => 'time'],
            'rituels.relance_fin' => ['libelle' => 'Dernière relance', 'defaut' => '17:00', 'type' => 'time'],
            'rituels.relance_intervalle' => ['libelle' => 'Intervalle des relances (heures)', 'defaut' => '2', 'type' => 'number'],
            'rituels.rapport' => ['libelle' => 'Rapport du soir', 'defaut' => '18:30', 'type' => 'time'],
            'rituels.preparation' => ['libelle' => 'Préparation du lendemain', 'defaut' => '21:00', 'type' => 'time'],
            'suivi.rappel_matin' => ['libelle' => 'Rappel de ce qui traîne (matin)', 'defaut' => '10:00', 'type' => 'time'],
            'suivi.rappel_apres_midi' => ['libelle' => 'Rappel de ce qui traîne (après-midi)', 'defaut' => '15:00', 'type' => 'time'],
            'suivi.delai_reponse' => ['libelle' => 'Rappeler un message sans réponse après (heures)', 'defaut' => '48', 'type' => 'number'],
            'suivi.delai_relance' => ['libelle' => 'Proposer de relancer un destinataire muet après (jours)', 'defaut' => '4', 'type' => 'number'],
            'courriels.reprise_par_jour' => ['libelle' => 'Anciens mails expliqués par jour (0 pour aucun)', 'defaut' => '150', 'type' => 'number'],
            'agenda.rappel_minutes' => ['libelle' => 'Prévenir avant un rendez-vous (minutes)', 'defaut' => '30', 'type' => 'number'],
            'plan.taches_max' => ['libelle' => 'Tâches que Donalde place dans votre journée (0 pour aucune)', 'defaut' => '3', 'type' => 'number'],
            'alertes.silence_debut' => ['libelle' => 'Alertes sans son à partir de', 'defaut' => '22:00', 'type' => 'time'],
            'alertes.silence_fin' => ['libelle' => 'Alertes sans son jusqu’à', 'defaut' => '06:00', 'type' => 'time'],
            'finances.seuil_alerte' => ['libelle' => 'Seuil d\'alerte de trésorerie (FCFA)', 'defaut' => '100000', 'type' => 'number'],
            'finances.plafond_tirages' => ['libelle' => 'Plafond annuel des tirages sur le cabinet (FCFA)', 'defaut' => '2000000', 'type' => 'number'],
        ];
    }

    public function index(Panneaux $panneaux): View
    {
        $reglages = [];
        foreach (self::definitions() as $cle => $definition) {
            $reglages[$cle] = $definition + ['valeur' => Setting::lire($cle, $definition['defaut'])];
        }

        return view('core::pages.reglages', [
            'reglages' => $reglages,
            // Réglages propres à un module (adresse du bilan…), réservés au propriétaire.
            'panneaux' => Gate::allows('suivre') ? $panneaux->rendre('reglages') : [],
            'journal' => AuditLog::query()->depuisRemiseANeuf()->with('utilisateur:id,name')->latest()->limit(15)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $regles = [];
        foreach (self::definitions() as $cle => $definition) {
            $champ = str_replace('.', '__', $cle);
            $regles[$champ] = $definition['type'] === 'time'
                ? ['required', 'date_format:H:i']
                : ['required', 'integer', 'min:0'];
        }

        $donnees = $request->validate($regles);

        foreach ($donnees as $champ => $valeur) {
            Setting::ecrire(str_replace('__', '.', $champ), (string) $valeur);
        }

        AuditLog::noter('reglages.modifies', null, $donnees);

        return back()->with('succes', 'Réglages enregistrés.');
    }
}

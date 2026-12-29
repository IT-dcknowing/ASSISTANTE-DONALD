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
     * Rendez-vous automatiques de Donalde : chacun a ses heures et peut être coupé.
     *
     * @var array<string, array{titre: string, icone: string, aide: string}>
     */
    public const RENDEZ_VOUS = [
        'briefing' => ['titre' => 'Briefing du matin', 'icone' => 'soleil', 'aide' => 'Ce qui a été fait hier, le programme du jour et les urgences.'],
        'relance' => ['titre' => 'Relances', 'icone' => 'message', 'aide' => 'Dans la journée : ce qui reste ouvert.'],
        'rapport' => ['titre' => 'Rapport du soir', 'icone' => 'rapports', 'aide' => 'Ce qui est fait, ce qui reste et ce qui est reporté.'],
        'preparation' => ['titre' => 'Préparation du lendemain', 'icone' => 'agenda', 'aide' => 'Les rendez-vous et les tâches de demain.'],
        'rappel_matin' => ['titre' => 'Rappel de ce qui traîne, le matin', 'icone' => 'eclair', 'aide' => 'Une seule alerte pour tout ce qui attend votre retour.'],
        'rappel_apres_midi' => ['titre' => 'Rappel de ce qui traîne, l’après-midi', 'icone' => 'eclair', 'aide' => 'Le même rappel, plus tard dans la journée.'],
        'equipe' => ['titre' => 'Rapport de l’équipe', 'icone' => 'utilisateurs', 'aide' => 'Chaque semaine, quand TaskFlow est relié.'],
    ];

    public const JOURS = ['1' => 'Lundi', '2' => 'Mardi', '3' => 'Mercredi', '4' => 'Jeudi', '5' => 'Vendredi', '6' => 'Samedi', '7' => 'Dimanche'];

    /**
     * Réglages modifiables, avec leur valeur par défaut. Types : time (HH:MM),
     * number (entier), bool (1 ou 0), jour (1 = lundi … 7 = dimanche).
     *
     * @return array<string, array{libelle: string, defaut: string, type: string, rdv?: string, champ?: string}>
     */
    public static function definitions(): array
    {
        return [
            'rituels.briefing_actif' => ['libelle' => 'Briefing du matin, activé', 'defaut' => '1', 'type' => 'bool', 'rdv' => 'briefing'],
            'rituels.briefing' => ['libelle' => 'Briefing du matin', 'defaut' => '07:00', 'type' => 'time', 'rdv' => 'briefing', 'champ' => 'Heure'],
            'rituels.relance_actif' => ['libelle' => 'Relances, activées', 'defaut' => '1', 'type' => 'bool', 'rdv' => 'relance'],
            'rituels.relance_debut' => ['libelle' => 'Première relance', 'defaut' => '09:00', 'type' => 'time', 'rdv' => 'relance', 'champ' => 'Première'],
            'rituels.relance_fin' => ['libelle' => 'Dernière relance', 'defaut' => '17:00', 'type' => 'time', 'rdv' => 'relance', 'champ' => 'Dernière'],
            'rituels.relance_intervalle' => ['libelle' => 'Intervalle des relances (heures)', 'defaut' => '2', 'type' => 'number', 'rdv' => 'relance', 'champ' => 'Toutes les (heures)'],
            'rituels.rapport_actif' => ['libelle' => 'Rapport du soir, activé', 'defaut' => '1', 'type' => 'bool', 'rdv' => 'rapport'],
            'rituels.rapport' => ['libelle' => 'Rapport du soir', 'defaut' => '18:30', 'type' => 'time', 'rdv' => 'rapport', 'champ' => 'Heure'],
            'rituels.preparation_actif' => ['libelle' => 'Préparation du lendemain, activée', 'defaut' => '1', 'type' => 'bool', 'rdv' => 'preparation'],
            'rituels.preparation' => ['libelle' => 'Préparation du lendemain', 'defaut' => '21:00', 'type' => 'time', 'rdv' => 'preparation', 'champ' => 'Heure'],
            'suivi.rappel_matin_actif' => ['libelle' => 'Rappel de ce qui traîne (matin), activé', 'defaut' => '1', 'type' => 'bool', 'rdv' => 'rappel_matin'],
            'suivi.rappel_matin' => ['libelle' => 'Rappel de ce qui traîne (matin)', 'defaut' => '10:00', 'type' => 'time', 'rdv' => 'rappel_matin', 'champ' => 'Heure'],
            'suivi.rappel_apres_midi_actif' => ['libelle' => 'Rappel de ce qui traîne (après-midi), activé', 'defaut' => '1', 'type' => 'bool', 'rdv' => 'rappel_apres_midi'],
            'suivi.rappel_apres_midi' => ['libelle' => 'Rappel de ce qui traîne (après-midi)', 'defaut' => '15:00', 'type' => 'time', 'rdv' => 'rappel_apres_midi', 'champ' => 'Heure'],
            'equipe.rapport_actif' => ['libelle' => 'Rapport hebdomadaire de l’équipe, activé', 'defaut' => '1', 'type' => 'bool', 'rdv' => 'equipe'],
            'equipe.rapport_jour' => ['libelle' => 'Jour du rapport de l’équipe', 'defaut' => (string) config('integrations.equipe.envoi_jour', 5), 'type' => 'jour', 'rdv' => 'equipe', 'champ' => 'Jour'],
            'equipe.rapport_heure' => ['libelle' => 'Heure du rapport de l’équipe', 'defaut' => (string) config('integrations.equipe.envoi_heure', '18:30'), 'type' => 'time', 'rdv' => 'equipe', 'champ' => 'Heure'],
            'suivi.delai_reponse' => ['libelle' => 'Rappeler un message sans réponse après (heures)', 'defaut' => '48', 'type' => 'number'],
            'suivi.delai_relance' => ['libelle' => 'Proposer de relancer un destinataire muet après (jours)', 'defaut' => '4', 'type' => 'number'],
            'courriels.reprise_par_jour' => ['libelle' => 'Anciens mails expliqués par jour (0 pour aucun)', 'defaut' => '150', 'type' => 'number'],
            'agenda.rappel_minutes' => ['libelle' => 'Prévenir avant un rendez-vous (minutes)', 'defaut' => '30', 'type' => 'number'],
            'plan.taches_max' => ['libelle' => 'Tâches que Donalde place dans votre journée (0 pour aucune)', 'defaut' => '3', 'type' => 'number'],
            'alertes.silence_debut' => ['libelle' => 'Alertes sans son à partir de', 'defaut' => '22:00', 'type' => 'time'],
            'alertes.silence_fin' => ['libelle' => 'Alertes sans son jusqu’à', 'defaut' => '06:00', 'type' => 'time'],
            'finances.seuil_alerte' => ['libelle' => 'Seuil d\'alerte de trésorerie (FCFA)', 'defaut' => '100000', 'type' => 'number'],
            'finances.plafond_tirages' => ['libelle' => 'Plafond annuel des tirages sur le cabinet (FCFA)', 'defaut' => '2000000', 'type' => 'number'],
            'veille.plafond_recherche' => ['libelle' => 'Recherches sur internet : plafond par recherche (dollars, 0 pour les couper)', 'defaut' => '1', 'type' => 'number'],
            'veille.plafond_mois' => ['libelle' => 'Recherches sur internet : plafond du mois (dollars)', 'defaut' => '20', 'type' => 'number'],
        ];
    }

    public static function valeur(string $cle): string
    {
        return (string) Setting::lire($cle, self::definitions()[$cle]['defaut']);
    }

    /**
     * @return list<mixed>
     */
    public static function regle(string $type): array
    {
        return match ($type) {
            'time' => ['required', 'date_format:H:i'],
            'bool' => ['required', 'boolean'],
            'jour' => ['required', 'integer', 'between:1,7'],
            default => ['required', 'integer', 'min:0'],
        };
    }

    public function index(Panneaux $panneaux): View
    {
        $reglages = [];
        foreach (self::definitions() as $cle => $definition) {
            $reglages[$cle] = $definition + ['valeur' => Setting::lire($cle, $definition['defaut'])];
        }

        return view('core::pages.reglages', [
            'reglages' => $reglages,
            'rendezVous' => self::RENDEZ_VOUS,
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
            $regles[$champ] = self::regle($definition['type']);
        }

        $donnees = $request->validate($regles);

        foreach ($donnees as $champ => $valeur) {
            Setting::ecrire(str_replace('__', '.', $champ), (string) $valeur);
        }

        AuditLog::noter('reglages.modifies', null, $donnees);

        return back()->with('succes', 'Réglages enregistrés.');
    }
}

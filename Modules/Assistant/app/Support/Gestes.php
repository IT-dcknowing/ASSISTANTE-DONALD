<?php

namespace Modules\Assistant\Support;

/**
 * Ce que Donalde est en train de faire, dit comme elle le dirait : jamais le
 * nom technique d'un outil, jamais un résultat annoncé avant qu'il soit connu.
 */
final class Gestes
{
    /** Ce qui s'affiche quand une action n'a pas de phrase à elle. */
    public const AUTRE = 'Je regarde dans l’application';

    public const FICHIERS = 'Je travaille sur les fichiers';

    public const CALCULS = 'Je fais les calculs et les vérifications';

    private const PHRASES = [
        // Agenda
        'lister_agenda' => 'Je regarde l’agenda',
        'bilan_agenda' => 'Je relis l’agenda des derniers jours',
        'chercher_creneaux' => 'Je cherche un créneau libre',
        'creer_evenement' => 'Je place le rendez-vous dans l’agenda',
        'modifier_evenement' => 'Je modifie le rendez-vous',
        'supprimer_evenement' => 'Je m’occupe du rendez-vous à retirer',

        // Tâches et plan de match
        'lister_taches' => 'Je regarde les tâches',
        'creer_tache' => 'J’ajoute la tâche',
        'mettre_a_jour_tache' => 'Je mets la tâche à jour',
        'supprimer_tache' => 'Je m’occupe de la tâche à retirer',
        'restaurer_tache' => 'Je récupère la tâche supprimée',
        'planifier_taches' => 'Je place les tâches dans l’agenda',
        'consulter_plan' => 'Je relis les objectifs et les projets',
        'enregistrer_element_plan' => 'Je mets à jour le plan de match',
        'pointer_routine' => 'Je pointe la routine',
        'supprimer_objectif' => 'Je m’occupe de l’objectif à retirer',
        'supprimer_projet' => 'Je m’occupe du projet à retirer',
        'supprimer_routine' => 'Je m’occupe de la routine à retirer',

        // À suivre, réglages, rapports
        'points_a_suivre' => 'Je passe en revue ce qui attend',
        'traiter_point_a_suivre' => 'Je traite ce point',
        'gerer_reglages' => 'Je regarde les réglages',
        'bilan_du_mois' => 'Je regarde le bilan du mois',
        'lire_rapports' => 'Je relis les points précédents',
        'supprimer_rapport' => 'Je m’occupe du rapport à retirer',

        // Contacts, clients, missions
        'rechercher_contacts' => 'Je cherche dans les contacts',
        'enregistrer_contact' => 'J’enregistre la fiche du contact',
        'supprimer_contact' => 'Je m’occupe du contact à retirer',
        'rechercher_tiers' => 'Je cherche la fiche du client',
        'enregistrer_tiers' => 'J’enregistre la fiche',
        'supprimer_tiers' => 'Je m’occupe de la fiche à retirer',
        'echeances_missions' => 'Je vérifie les échéances des missions',
        'enregistrer_mission' => 'J’enregistre la mission',
        'supprimer_mission' => 'Je m’occupe de la mission à retirer',
        'traiter_echeance_mission' => 'Je mets l’échéance à jour',
        'noter_interaction' => 'Je note l’échange dans l’historique',
        'supprimer_interaction' => 'Je m’occupe de l’échange à retirer',

        // Courriels, messages, envois
        'lire_courriels' => 'Je parcours les courriels',
        'resume_anciens_courriels' => 'Je relis le résumé de vos anciens mails',
        'lire_contenu_courriel' => 'Je lis le courriel',
        'traiter_courriel' => 'Je mets à jour le suivi du courriel',
        'traiter_proposition_courriel' => 'Je traite la proposition tirée du courriel',
        'preparer_message' => 'Je prépare le message',
        'preparer_envoi' => 'Je prépare le courriel',
        'envoyer_apres_validation' => 'Je m’occupe de l’envoi',
        'envoyer_sms' => 'Je m’occupe du SMS',
        'envoyer_whatsapp_tiers' => 'Je m’occupe du message WhatsApp',
        'lire_whatsapp' => 'Je lis les messages WhatsApp',
        'lister_envois' => 'Je regarde les envois',
        'annuler_envoi' => 'J’arrête l’envoi',

        // Finances
        'soldes_tresorerie' => 'Je vérifie les soldes',
        'lister_mouvements' => 'Je relis les mouvements',
        'proposer_mouvement' => 'Je saisis le mouvement, à valider',
        'modifier_mouvement' => 'Je corrige le mouvement',
        'valider_mouvement' => 'Je m’occupe de la validation',
        'supprimer_mouvement' => 'Je m’occupe du mouvement à retirer',
        'proposer_transfert' => 'Je note le transfert, à valider',
        'ajouter_paiement_recurrent' => 'J’ajoute l’échéance',
        'gerer_paiement_recurrent' => 'Je regarde les échéances à payer',
        'supprimer_paiement_recurrent' => 'Je m’occupe de l’échéance à retirer',
        'gerer_budget' => 'Je regarde le budget',
        'supprimer_ligne_budget' => 'Je m’occupe de la ligne de budget à retirer',

        // Applications du cabinet, équipe, documents
        'consulter_taskflow' => 'Je regarde les tâches du cabinet dans TaskFlow',
        'modifier_tache_taskflow' => 'Je mets la tâche à jour dans TaskFlow',
        'supprimer_tache_taskflow' => 'Je m’occupe de la tâche à retirer dans TaskFlow',
        'suivi_equipe' => 'Je regarde où en est l’équipe',
        'agir_application_flow' => 'Je passe par l’application du cabinet',
        'comptes_relies' => 'Je vérifie vos comptes reliés',
        'chercher_documents' => 'Je cherche dans vos documents',
        'ranger_document' => 'Je range le document',
        'google_drive' => 'Je cherche dans Google Drive',
        'remplir_fichier' => 'Je m’occupe du fichier à remplir',
        'rechercher_internet' => 'Je cherche sur internet et je vérifie les sources',
        'lire_style_site' => 'Je regarde le style du site',

        // Mémoire, réunions, discussions, travaux
        'consulter_memoire' => 'Je relis mes notes',
        'enregistrer_memoire' => 'Je le retiens',
        'supprimer_memoire' => 'Je m’occupe de la note à effacer',
        'lire_reunions' => 'Je relis les réunions',
        'gerer_reunion' => 'Je m’occupe de la réunion',
        'supprimer_reunion' => 'Je m’occupe de la réunion à retirer',
        'gerer_discussions' => 'Je cherche dans nos discussions',
        'supprimer_discussion' => 'Je m’occupe de la discussion à retirer',
        'lancer_travail' => 'Je confie ce travail à un agent',
        'suivre_travaux' => 'Je regarde où en sont les travaux',
        'supprimer_travail' => 'Je m’occupe du travail à retirer',
    ];

    public static function pour(string $outil): string
    {
        return self::PHRASES[$outil] ?? self::AUTRE;
    }

    public static function connait(string $outil): bool
    {
        return isset(self::PHRASES[$outil]);
    }
}

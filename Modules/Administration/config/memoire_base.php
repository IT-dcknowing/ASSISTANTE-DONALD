<?php

/*
| Mémoire de base : ce que Donalde sait de son propriétaire dès l'installation.
|
| Le texte n'est pas recopié ici : il est lu dans le cahier des charges à
| chaque chargement (`donalde:memoire:charger`, lancé aussi après `migrate`).
| Ce fichier dit seulement quelles parties sont prises. Le reste (technique,
| développement, fonctions à construire) n'entre pas en mémoire.
|
| Entrée : [clé stable, titre, section « ## N. », parties « ### … » ('' = le
| texte avant la première), lignes à laisser (sans), lignes seules gardées (garder)].
| Une ligne laissée ou gardée se désigne par quelques-uns de ses mots.
| par_colonne : tableau dont chaque colonne est une liste à part.
*/
return [
    'fichier' => 'docs/cahier-des-charges.md',

    'categories' => [
        'plan-et-habitudes' => [
            'nom' => 'Plan et habitudes',
            'description' => 'Pôles, plan de match, routines et rendez-vous de suivi, d’après le cahier des charges.',
            'icone' => 'soleil',
            'entrees' => [
                ['cle' => 'poles', 'titre' => 'Les six pôles et ce qui va dans chacun', 'section' => 2, 'parties' => ['']],
                ['cle' => 'bilan-2024', 'titre' => 'Plan de match 2024 : ce qui a marché et ce qui a bloqué', 'section' => 8, 'parties' => ['Ce que révèle ton fichier']],
                ['cle' => 'methode', 'titre' => 'Méthode de suivi du plan de match, d’après Jim Rohn', 'section' => 8, 'parties' => ['Ce que Donalde apporte']],
                ['cle' => 'domaines', 'titre' => 'Domaines du plan, types de lignes et rendez-vous fixes', 'section' => 8, 'parties' => ['Comment le plan entre dans Donalde'], 'sans' => ['Reprise du fichier', 'Elles restent sur ton serveur']],
                ['cle' => 'nouveau-depart', 'titre' => 'Nouveau départ du plan en 2027', 'section' => 9, 'parties' => ['', 'Mettre le plan à jour en cinq étapes']],
                ['cle' => 'tri-2024', 'titre' => 'Lignes de 2024 : à garder, relancer, réévaluer ou clore', 'section' => 9, 'parties' => ['Tri des lignes de 2024']],
                ['cle' => 'cycles', 'titre' => 'Objectif, projet, routine : contenu et états', 'section' => 16, 'parties' => ['Trois éléments, trois cycles de vie']],
                ['cle' => 'rendez-vous', 'titre' => 'Rendez-vous de mise à jour : soir, samedi, mois, trimestre, décembre', 'section' => 16, 'parties' => ['Les rendez-vous de mise à jour']],
                ['cle' => 'regles-plan', 'titre' => 'Règles du plan : peu de choses en même temps, sommeil, prochaine action', 'section' => 16, 'parties' => ['Règles qui évitent de retomber']],
            ],
        ],

        'regles-du-cabinet' => [
            'nom' => 'Règles du cabinet',
            'description' => 'Clients, équipe, réunions, formation et recouvrement à DC-KNOWING, d’après le cahier des charges.',
            'icone' => 'journal',
            'entrees' => [
                // Écarté : l'étape « Exécuter avec toi », remplacée depuis par l'envoi dès l'ordre donné.
                ['cle' => 'aiguillage', 'titre' => 'Où va chaque tâche : cabinet, interlocuteur ou personnel', 'section' => 9, 'parties' => ['Règle d\'aiguillage'], 'sans' => ['Exécuter avec toi']],
                ['cle' => 'canaux', 'titre' => 'Canaux du cabinet pour écrire aux clients', 'section' => 14, 'parties' => ['1. Des canaux qui appartiennent au cabinet']],
                ['cle' => 'signaux', 'titre' => 'Signaux d’alerte sur les clients (impôts, CNPS, insatisfaction, silence, impayés)', 'section' => 14, 'parties' => ['3. Détection des signaux d\'alerte']],
                ['cle' => 'incidents', 'titre' => 'Incidents clients : déclaration et tableau de santé', 'section' => 14, 'parties' => ['4. Obligation de déclaration']],
                ['cle' => 'cadre-equipe', 'titre' => 'Cadre à poser avec l’équipe : charte, information, données', 'section' => 14, 'parties' => ['5. Cadre à poser avec l\'équipe']],
                ['cle' => 'organismes', 'titre' => 'Organismes à suivre pour les clients (DGI, CNPS, FDFP, CMU, OHADA, Douane)', 'section' => 15, 'parties' => ['Sources surveillées'], 'sans' => ['Les adresses exactes de chaque site']],
                ['cle' => 'fiche-client', 'titre' => 'Ce que doit contenir la fiche d’un client', 'section' => 15, 'parties' => ['Prérequis : la fiche client']],
                ['cle' => 'point-rh', 'titre' => 'Point sur le personnel : quand et quoi', 'section' => 17, 'parties' => ['Le point RH']],
                ['cle' => 'alertes-rh', 'titre' => 'Alertes sur le personnel (absences, demandes, paie, contrats, congés)', 'section' => 17, 'parties' => ['Alertes']],
                ['cle' => 'pointage', 'titre' => 'Retards et absences : motifs, justificatifs et délais', 'section' => 17, 'parties' => ['Rappels de pointage'], 'sans' => ['l\'enregistre dans RH Flow', 'Les rappels passent par la bulle']],
                ['cle' => 'confidentialite-rh', 'titre' => 'Confidentialité des salaires et des dossiers du personnel', 'section' => 17, 'parties' => ['Confidentialité']],
                ['cle' => 'taches-equipe', 'titre' => 'Suivi des tâches de l’équipe dans TaskFlow', 'section' => 18, 'parties' => ['Suivi des tâches dans TaskFlow']],
                ['cle' => 'evaluation', 'titre' => 'Évaluation du personnel : critères et périodes', 'section' => 18, 'parties' => ['Évaluation du personnel']],
                ['cle' => 'rapport-client', 'titre' => 'Dossier et rapport mensuel de chaque client', 'section' => 19, 'parties' => ['Le dossier unique du client', 'Rapport mensuel au client']],
                ['cle' => 'satisfaction', 'titre' => 'Enquêtes de satisfaction et pilotage des services', 'section' => 19, 'parties' => ['Enquête de satisfaction', 'Pilotage des services']],
                ['cle' => 'relances', 'titre' => 'Calendrier des relances pour factures impayées', 'section' => 20, 'parties' => ['Relances des clients']],
                ['cle' => 'fournisseurs', 'titre' => 'Priorités pour régler fournisseurs et partenaires', 'section' => 20, 'parties' => ['Plan de règlement des fournisseurs']],
                ['cle' => 'reunions', 'titre' => 'Réunions : avant, pendant, après', 'section' => 21, 'parties' => ['']],
                // Écarté : l'urgence FDFP du 10 décembre 2026, passée.
                ['cle' => 'formation', 'titre' => 'Département formation : FDFP, formations directes, séminaires, DCK Academy', 'section' => 22, 'parties' => [''], 'sans' => ['Urgence en cours']],
            ],
        ],

        'finances-cabinet-et-famille' => [
            'nom' => 'Finances : cabinet et famille',
            'description' => 'Trésoreries, budgets, financements et seuils, d’après le cahier des charges. Aucun solde ici.',
            'icone' => 'dossier',
            'entrees' => [
                ['cle' => 'tresoreries', 'titre' => 'Les quatre trésoreries, cabinet et perso séparés', 'section' => 10, 'parties' => ['', 'Trésoreries suivies']],
                ['cle' => 'budget-cabinet', 'titre' => 'Postes du budget du cabinet', 'section' => 10, 'parties' => ['Budget du cabinet'], 'par_colonne' => true],
                ['cle' => 'budget-famille', 'titre' => 'Postes du budget familial', 'section' => 10, 'parties' => ['Budget familial']],
                ['cle' => 'financements', 'titre' => 'Financements internes, externes et tirages sur le cabinet', 'section' => 10, 'parties' => ['Financement des trésoreries']],
                ['cle' => 'ecarts', 'titre' => 'Budget : seuils d’écart vert, orange, rouge', 'section' => 10, 'parties' => ['Exécution du budget']],
                ['cle' => 'rituels-finances', 'titre' => 'Finances : ce qui se fait chaque soir, chaque samedi, chaque mois', 'section' => 10, 'parties' => ['Saisie et rituels'], 'sans' => ['Relevé BOA']],
                ['cle' => 'depenses-perso', 'titre' => 'Dépenses personnelles : jamais à la charge du cabinet', 'section' => 20, 'parties' => ['Dépenses des tâches personnelles']],
            ],
        ],

        'classement-des-documents' => [
            'nom' => 'Classement des documents',
            'description' => 'Deux Drive, dossiers, noms de fichiers et prudence, d’après le cahier des charges.',
            'icone' => 'dossier',
            'entrees' => [
                ['cle' => 'deux-drive', 'titre' => 'Deux Drive : cabinet et personnel', 'section' => 13, 'parties' => ['Deux Drive, deux rôles']],
                ['cle' => 'arborescence', 'titre' => 'Dossiers de chaque Drive', 'section' => 13, 'parties' => ['Arborescence proposée']],
                ['cle' => 'nommage', 'titre' => 'Comment nommer un fichier', 'section' => 11, 'parties' => ['Où elles sont rangées'], 'garder' => ['Chaque fichier est renommé']],
                ['cle' => 'telechargements', 'titre' => 'Téléchargements de l’ordinateur : à classer chaque soir', 'section' => 13, 'parties' => ['Le dossier Téléchargements']],
                ['cle' => 'remise-en-ordre', 'titre' => 'Remettre les archives en ordre sans rien perdre', 'section' => 13, 'parties' => ['Remettre l\'existant en ordre']],
                ['cle' => 'prudence', 'titre' => 'Envoi et partage des documents : règles de prudence', 'section' => 11, 'parties' => ['Règles de prudence']],
            ],
        ],
    ],
];

<?php

return [
    'name' => 'Integrations',

    /*
    | WhatsApp Cloud API (Meta). Donalde ne répond qu'au numéro du propriétaire :
    | elle n'écrit jamais d'elle-même à un tiers (cahier §1, règle de prudence).
    */
    'whatsapp' => [
        'jeton' => env('WHATSAPP_TOKEN'),
        'numero_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'jeton_verification' => env('WHATSAPP_VERIFY_TOKEN'),
        'secret_app' => env('WHATSAPP_APP_SECRET'),
        'proprietaire' => env('WHATSAPP_OWNER_NUMBER'),
        'version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        // Modèle de message approuvé par Meta, utilisé hors de la fenêtre de 24 h.
        'modele_rituel' => env('WHATSAPP_TEMPLATE_RITUEL'),
        'langue_modele' => env('WHATSAPP_TEMPLATE_LANGUE', 'fr'),
    ],

    /*
    | Applications « Flow » du cabinet (un jeton par application).
    | Elles s'activent dès que leur API /api/donald est publiée.
    | URL et jeton se règlent dans .env ou dans Administration › Connexions.
    */
    'applications' => [
        'taskflow' => ['nom' => 'TASKFLOW', 'role' => 'Tâches et dossiers du cabinet', 'disponible' => true, 'url' => env('TASKFLOW_URL'), 'jeton' => env('TASKFLOW_TOKEN')],
        'cellflow' => ['nom' => 'SELFLOW', 'role' => 'Ventes, clients et abonnements des entreprises', 'disponible' => true, 'url' => env('SELFLOW_URL', env('CELLFLOW_URL')), 'jeton' => env('SELFLOW_TOKEN', env('CELLFLOW_TOKEN'))],
        'contaflow' => ['nom' => 'COMPTAFLOW', 'role' => 'Comptabilité des entreprises', 'disponible' => true, 'url' => env('COMPTAFLOW_URL', env('CONTAFLOW_URL')), 'jeton' => env('COMPTAFLOW_TOKEN', env('CONTAFLOW_TOKEN'))],
        'legalflow' => ['nom' => 'LEGALFLOW', 'role' => 'Suivi juridique et conformité', 'disponible' => false, 'url' => env('LEGALFLOW_URL'), 'jeton' => env('LEGALFLOW_TOKEN')],
        'rhflow' => ['nom' => 'RH-FLOW', 'role' => 'Employés, contrats et congés', 'disponible' => true, 'url' => env('RHFLOW_URL'), 'jeton' => env('RHFLOW_TOKEN')],
        'gpflow' => ['nom' => 'GP-FLOW', 'role' => 'Pointages et présences', 'disponible' => true, 'url' => env('GPFLOW_URL'), 'jeton' => env('GPFLOW_TOKEN')],
    ],

    /*
    | Application installée sur le même serveur : accès complet par son dossier, sans
    | rien y installer (docs/TASKFLOW-PAR-LE-ENV.md). L'adresse et le jeton de
    | l'application, s'ils sont réglés, passent avant.
    | compte : au nom de qui Donalde agit. droits : lire, ecrire, message, supprimer.
    */
    'ponts' => [
        'taskflow' => [
            'dossier' => env('TASKFLOW_DOSSIER'),
            // Seulement pour ouvrir une tâche dans le navigateur.
            'adresse' => env('TASKFLOW_ADRESSE'),
            'compte' => (int) env('TASKFLOW_COMPTE_ID', 0),
            'droits' => env('TASKFLOW_DROITS', 'lire,ecrire,message,supprimer'),
            // Programme PHP en ligne de commande, si celui trouvé seul ne convient pas.
            'php' => env('TASKFLOW_PHP'),
            'delai' => 90,
        ],
        // Posés par php artisan donalde:relier (docs/APPLICATIONS-FLOW.md).
        // entreprise : celle du propriétaire, prise quand il n'en nomme pas une autre.
        'cellflow' => [
            'dossier' => env('SELFLOW_DOSSIER'),
            'adresse' => env('SELFLOW_ADRESSE'),
            'compte' => (int) env('SELFLOW_COMPTE_ID', 0),
            'entreprise' => (int) env('SELFLOW_ENTREPRISE_ID', 0),
            // Compter les entreprises et suivre les abonnements de toute l'application. Les actions restent sur celles du compte.
            'vue_ensemble' => (bool) env('SELFLOW_VUE_ENSEMBLE', true),
            'droits' => env('SELFLOW_DROITS', 'lire,ecrire,supprimer'),
            'php' => env('SELFLOW_PHP'),
            'delai' => 90,
        ],
        'contaflow' => [
            'dossier' => env('COMPTAFLOW_DOSSIER'),
            'adresse' => env('COMPTAFLOW_ADRESSE'),
            'compte' => (int) env('COMPTAFLOW_COMPTE_ID', 0),
            'entreprise' => (int) env('COMPTAFLOW_ENTREPRISE_ID', 0),
            'droits' => env('COMPTAFLOW_DROITS', 'lire,ecrire,supprimer'),
            'php' => env('COMPTAFLOW_PHP'),
            'delai' => 90,
        ],
        'rhflow' => [
            'dossier' => env('RHFLOW_DOSSIER'),
            'adresse' => env('RHFLOW_ADRESSE'),
            'compte' => (int) env('RHFLOW_COMPTE_ID', 0),
            'entreprise' => (int) env('RHFLOW_ENTREPRISE_ID', 0),
            'droits' => env('RHFLOW_DROITS', 'lire,ecrire'),
            'php' => env('RHFLOW_PHP'),
            'delai' => 90,
        ],
        'gpflow' => [
            'dossier' => env('GPFLOW_DOSSIER'),
            'adresse' => env('GPFLOW_ADRESSE'),
            'compte' => (int) env('GPFLOW_COMPTE_ID', 0),
            'entreprise' => (int) env('GPFLOW_ENTREPRISE_ID', 0),
            'droits' => env('GPFLOW_DROITS', 'lire,ecrire'),
            'php' => env('GPFLOW_PHP'),
            'delai' => 90,
        ],
    ],

    /*
    | Lecture directe de la base d'une application, quand son API n'est pas installée.
    | Toujours en lecture seule : voir docs/TASKFLOW-LECTURE-DIRECTE.md. L'API, si elle
    | est réglée, passe avant. « compte » : numéro du compte dont on lit la société.
    */
    'bases' => [
        'taskflow' => [
            'compte' => (int) env('TASKFLOW_COMPTE_ID', 0),
            'connexion' => [
                'driver' => 'mysql',
                'host' => env('TASKFLOW_DB_HOST', 'localhost'),
                'port' => env('TASKFLOW_DB_PORT', '3306'),
                'database' => env('TASKFLOW_DB_DATABASE'),
                'username' => env('TASKFLOW_DB_USERNAME'),
                'password' => env('TASKFLOW_DB_PASSWORD'),
                // Certificat de l'hébergeur : à renseigner quand la base est sur un autre serveur.
                'certificat' => env('TASKFLOW_DB_SSL_CA'),
            ],
        ],
    ],

    /*
    | Suivi de l'équipe : photo horaire des tâches TASKFLOW et rapport hebdomadaire.
    | envoi_jour : 1 = lundi … 7 = dimanche. pointages : gpflow ou rhflow.
    */
    'equipe' => [
        'pointages' => env('INTEGRATIONS_POINTAGES'),
        'envoi_jour' => (int) env('EQUIPE_RAPPORT_JOUR', 5),
        'envoi_heure' => env('EQUIPE_RAPPORT_HEURE', '18:30'),
        'conservation_mois' => (int) env('EQUIPE_CONSERVATION_MOIS', 12),
    ],
];

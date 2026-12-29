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
        'cellflow' => ['nom' => 'SELFLOW', 'role' => 'Ventes et suivi commercial', 'disponible' => false, 'url' => env('SELFLOW_URL', env('CELLFLOW_URL')), 'jeton' => env('SELFLOW_TOKEN', env('CELLFLOW_TOKEN'))],
        'contaflow' => ['nom' => 'COMPTAFLOW', 'role' => 'Comptabilité', 'disponible' => false, 'url' => env('COMPTAFLOW_URL', env('CONTAFLOW_URL')), 'jeton' => env('COMPTAFLOW_TOKEN', env('CONTAFLOW_TOKEN'))],
        'legalflow' => ['nom' => 'LEGALFLOW', 'role' => 'Suivi juridique et conformité', 'disponible' => false, 'url' => env('LEGALFLOW_URL'), 'jeton' => env('LEGALFLOW_TOKEN')],
        'rhflow' => ['nom' => 'RH-FLOW', 'role' => 'Ressources humaines', 'disponible' => false, 'url' => env('RHFLOW_URL'), 'jeton' => env('RHFLOW_TOKEN')],
        'gpflow' => ['nom' => 'GP-FLOW', 'role' => 'Pointages et paie', 'disponible' => true, 'url' => env('GPFLOW_URL'), 'jeton' => env('GPFLOW_TOKEN')],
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
        'pointages' => env('INTEGRATIONS_POINTAGES', 'gpflow'),
        'envoi_jour' => (int) env('EQUIPE_RAPPORT_JOUR', 5),
        'envoi_heure' => env('EQUIPE_RAPPORT_HEURE', '18:30'),
        'conservation_mois' => (int) env('EQUIPE_CONSERVATION_MOIS', 12),
    ],
];

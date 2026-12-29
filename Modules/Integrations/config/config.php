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
    | Applications « Flow » du cabinet (lecture seule, jeton Sanctum par application).
    | TaskFlow est branchée ; les autres s'activent dès que leur API est publiée.
    | URL et jeton se règlent dans .env ou dans Administration › Connexions.
    */
    'applications' => [
        'taskflow' => ['nom' => 'TASKFLOW', 'role' => 'Tâches et dossiers du cabinet', 'disponible' => true, 'url' => env('TASKFLOW_URL'), 'jeton' => env('TASKFLOW_TOKEN')],
        'cellflow' => ['nom' => 'SELFLOW', 'role' => 'Ventes et suivi commercial', 'disponible' => false, 'url' => env('SELFLOW_URL', env('CELLFLOW_URL')), 'jeton' => env('SELFLOW_TOKEN', env('CELLFLOW_TOKEN'))],
        'contaflow' => ['nom' => 'COMPTAFLOW', 'role' => 'Comptabilité', 'disponible' => false, 'url' => env('COMPTAFLOW_URL', env('CONTAFLOW_URL')), 'jeton' => env('COMPTAFLOW_TOKEN', env('CONTAFLOW_TOKEN'))],
        'legalflow' => ['nom' => 'LEGALFLOW', 'role' => 'Suivi juridique et conformité', 'disponible' => false, 'url' => env('LEGALFLOW_URL'), 'jeton' => env('LEGALFLOW_TOKEN')],
        'rhflow' => ['nom' => 'RH-FLOW', 'role' => 'Ressources humaines', 'disponible' => false, 'url' => env('RHFLOW_URL'), 'jeton' => env('RHFLOW_TOKEN')],
        'gpflow' => ['nom' => 'GP-FLOW', 'role' => 'Gestion de la paie', 'disponible' => false, 'url' => env('GPFLOW_URL'), 'jeton' => env('GPFLOW_TOKEN')],
    ],
];

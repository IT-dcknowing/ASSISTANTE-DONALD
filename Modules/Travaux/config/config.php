<?php

return [
    'name' => 'Travaux',

    /*
    | Travaux longs confiés à Donalde (Claude Managed Agents) : analyse de gros
    | fichiers, rapports Word, Excel, PowerPoint, PDF, CSV, graphiques, recherche
    | web. « actif », « recherche_web », « duree_max_minutes » et « budget_usd »
    | se règlent aussi dans la console d'administration (oui / non, nombres).
    */
    'agent' => [
        'actif' => env('TRAVAUX_AGENT_ACTIF', 'oui'),
        'recherche_web' => env('TRAVAUX_RECHERCHE_WEB', 'oui'),
        // Effort de réflexion du modèle pour les travaux (low, medium, high, xhigh, max).
        'effort' => env('TRAVAUX_EFFORT', 'high'),
        // Agents au travail en même temps ; les travaux suivants attendent qu'une place se libère.
        'simultanes' => env('TRAVAUX_SIMULTANES', 5),
        // Au-delà, le travail est interrompu (minutes).
        'duree_max_minutes' => env('TRAVAUX_DUREE_MAX', 120),
        // Plafond de dépense par travail, en dollars US (prix publics Anthropic). 0 = sans plafond.
        'budget_usd' => env('TRAVAUX_BUDGET_USD', 25),
        // Bibliothèques Python préinstallées dans le bac à sable de l'agent.
        'paquets_python' => ['pandas', 'openpyxl', 'xlsxwriter', 'python-docx', 'python-pptx', 'reportlab', 'matplotlib', 'pdfplumber'],
        // Compétences Anthropic prêtes à l'emploi pour les documents.
        'competences' => ['docx', 'xlsx', 'pptx', 'pdf'],
    ],

    'fichiers' => [
        'extensions' => ['pdf', 'xlsx', 'xls', 'csv', 'docx', 'pptx', 'txt', 'md', 'json', 'png', 'jpg', 'jpeg', 'webp'],
        'taille_max_ko' => (int) env('TRAVAUX_TAILLE_MAX', 51200),
        'nombre_max' => 10,
    ],

    'suivi' => [
        // Intervalle entre deux relevés de l'avancement (secondes).
        'intervalle' => (int) env('TRAVAUX_INTERVALLE', 5),
        // Durée d'un passage dans la file d'attente avant de se relancer (secondes) ; il s'arrête
        // plus tôt dès qu'autre chose attend, pour que plusieurs agents avancent avec un seul processus :
        // à garder sous le « retry_after » de la file (90 s par défaut).
        'passage_secondes' => (int) env('TRAVAUX_PASSAGE', 50),
        // Incidents de communication consécutifs tolérés avant d'abandonner.
        'incidents_max' => (int) env('TRAVAUX_INCIDENTS_MAX', 10),
    ],
];

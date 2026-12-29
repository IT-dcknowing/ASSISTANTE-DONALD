<?php

return [
    'name' => 'Courriels',

    /*
    | Boîte mail du propriétaire, lue en IMAP (lecture seule : Donalde ne
    | déplace, ne supprime et ne marque jamais un message comme lu).
    | Réglable depuis la console d'administration (catalogue « Boîte mail »).
    | Gmail / Outlook : activer IMAP et créer un mot de passe d'application.
    */
    'imap' => [
        'serveur' => env('COURRIELS_IMAP_SERVEUR'),
        'port' => env('COURRIELS_IMAP_PORT', 993),
        'identifiant' => env('COURRIELS_IMAP_IDENTIFIANT'),
        'mot_de_passe' => env('COURRIELS_IMAP_MOT_DE_PASSE'),
        'dossier' => env('COURRIELS_IMAP_DOSSIER', 'INBOX'),
        'delai' => (int) env('COURRIELS_IMAP_DELAI', 30),
    ],

    /*
    | Relève : premier passage limité aux N derniers jours, nombre maximal de
    | messages par relève et taille maximale lue par message (octets).
    */
    'releve' => [
        'premiers_jours' => 7,
        'maximum' => 100,
        'taille_max' => 2_000_000,
    ],

    /*
    | Lecture par Claude : un seul appel par message, jamais répété. Les
    | messages reçus il y a plus de N jours ne sont pas analysés, et le nombre
    | d'analyses par jour est plafonné (maîtrise du coût de l'API).
    */
    'analyse' => [
        'jours' => (int) env('COURRIELS_ANALYSE_JOURS', 7),
        'maximum_par_jour' => (int) env('COURRIELS_ANALYSE_MAX_JOUR', 150),
    ],
];

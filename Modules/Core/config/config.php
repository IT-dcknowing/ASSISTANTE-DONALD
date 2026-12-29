<?php

return [
    'name' => 'Core',

    /*
    | Compte créé par le seeder sur une installation neuve (facultatif).
    */
    'proprietaire' => [
        'email' => env('DONALDE_PROPRIETAIRE_EMAIL'),
        'mot_de_passe' => env('DONALDE_PROPRIETAIRE_MOT_DE_PASSE'),
    ],

    /*
    | Accès initiaux lus dans .env quand scripts/acces.env est absent.
    | Les comptes manquants sont créés à chaque « php artisan migrate ».
    */
    'acces' => [
        'SUPERADMIN_NOM' => env('SUPERADMIN_NOM'),
        'SUPERADMIN_EMAIL' => env('SUPERADMIN_EMAIL'),
        'SUPERADMIN_MOT_DE_PASSE' => env('SUPERADMIN_MOT_DE_PASSE'),
        'ADMIN_NOM' => env('ADMIN_NOM'),
        'ADMIN_EMAIL' => env('ADMIN_EMAIL', env('DONALDE_PROPRIETAIRE_EMAIL')),
        'ADMIN_MOT_DE_PASSE' => env('ADMIN_MOT_DE_PASSE', env('DONALDE_PROPRIETAIRE_MOT_DE_PASSE')),
    ],

    /*
    | Code de connexion envoyé par mail (choix de chaque compte, désactivé au
    | départ). Boîte d'envoi facultative : vide, le code part de la boîte SMTP
    | habituelle de Donalde. Se règle aussi dans la console, Clés et connexions.
    */
    'code_mail' => [
        'serveur' => env('CODE_MAIL_SERVEUR'),
        'port' => env('CODE_MAIL_PORT', 465),
        'utilisateur' => env('CODE_MAIL_UTILISATEUR'),
        'mot_de_passe' => env('CODE_MAIL_MOT_DE_PASSE'),
        'expediteur' => env('CODE_MAIL_EXPEDITEUR'),
    ],

    /*
    | Chemins non standard : les robots qui sondent /admin, /api/v1, /wp-admin…
    | ne trouvent rien. À personnaliser par serveur dans .env.
    */
    'chemins' => [
        'administration' => trim((string) env('DONALDE_CHEMIN_ADMIN', 'console-dck'), '/'),
        'api' => trim((string) env('DONALDE_CHEMIN_API', 'passerelle'), '/'),
    ],

    /*
    | Sondes : au-delà de N requêtes vers des chemins piégés, l'adresse IP est
    | bloquée pendant la durée indiquée (minutes).
    */
    'sondes' => [
        'seuil' => (int) env('DONALDE_SONDES_SEUIL', 8),
        'blocage_minutes' => (int) env('DONALDE_SONDES_BLOCAGE', 60),
    ],

    /*
    | Alertes sur le téléphone et l'ordinateur, application fermée. Aucun compte
    | externe : notifications web chiffrées pour les navigateurs, relève régulière
    | pour l'application Android.
    */
    'alertes' => [
        // Seuls services de notification auxquels le serveur accepte d'écrire (navigateurs connus).
        'services' => ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'],
        // Un appareil resté muet aussi longtemps doit être réactivé.
        'inactivite_jours' => 90,
        'max_par_utilisateur' => 6,
    ],

    /*
    | Alertes et rappels autonomes, adressés au seul propriétaire. « database »
    | alimente la cloche ; ajouter « whatsapp » pour les recevoir aussi sur son
    | WhatsApp. Les heures et le délai se règlent dans l'écran Réglages.
    */
    'rappels' => [
        'canaux' => array_filter(explode(',', (string) env('DONALDE_CANAUX_RAPPELS', 'database'))),
    ],
];

<?php

return [
    'name' => 'Messages',

    /*
    | Adresse de réponse des e-mails envoyés par Donalde (celle du propriétaire).
    | Réglable depuis la console d'administration (catalogue « E-mail (SMTP) »).
    | À défaut, l'adresse d'expédition sert aussi d'adresse de réponse.
    */
    'repondre_a' => env('MESSAGES_REPONDRE_A'),
];

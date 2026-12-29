<?php

return [
    'name' => 'Agenda',

    /*
    | Google Calendar : un calendrier par pôle (Cabinet, Famille, Église, Études, Social…).
    | Laisser vide pour un agenda local uniquement.
    */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_REFRESH_TOKEN'),
        'refresh_token_2' => env('GOOGLE_REFRESH_TOKEN_2'),
        'calendriers' => [
            'cabinet' => env('GOOGLE_CALENDAR_CABINET'),
            'famille' => env('GOOGLE_CALENDAR_FAMILLE'),
            'eglise' => env('GOOGLE_CALENDAR_EGLISE'),
            'etudes' => env('GOOGLE_CALENDAR_ETUDES'),
            'social' => env('GOOGLE_CALENDAR_SOCIAL'),
            'spirituel' => env('GOOGLE_CALENDAR_SPIRITUEL'),
            'couple' => env('GOOGLE_CALENDAR_COUPLE'),
            'sante' => env('GOOGLE_CALENDAR_SANTE'),
            'finances' => env('GOOGLE_CALENDAR_FINANCES'),
        ],
    ],
];

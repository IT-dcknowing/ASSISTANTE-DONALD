<?php

return [
    'name' => 'Reunions',

    /*
    | Réunions : Donalde écoute (reconnaissance vocale du navigateur et, si la
    | transcription serveur ElevenLabs est branchée, enregistrement audio par
    | morceaux), puis rédige le compte rendu sans aucun outil de l'application.
    */
    'audio' => [
        // Taille maximale d'un morceau audio (kilo-octets) ; un morceau dure environ 60 secondes.
        'taille_max_ko' => (int) env('REUNIONS_AUDIO_TAILLE_MAX', 20480),
    ],

    'rapport' => [
        // Au-delà, la transcription est résumée par parties avant la synthèse finale.
        'caracteres_par_partie' => (int) env('REUNIONS_CARACTERES_PAR_PARTIE', 40000),
    ],
];

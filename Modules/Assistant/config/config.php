<?php

return [
    'name' => 'Assistant',

    'proprietaire' => env('DONALDE_PROPRIETAIRE', 'KEYMAN Constant'),

    /*
    | Moteur Claude (clé API Anthropic, facturée à l'usage — fixer un plafond dans la Console).
    */
    'claude' => [
        'cle_api' => env('ANTHROPIC_API_KEY'),
        'modele' => env('DONALDE_MODELE', 'claude-opus-5-5'),
        'effort' => env('DONALDE_EFFORT', 'medium'),
        'max_tokens' => (int) env('DONALDE_MAX_TOKENS', 16000),
        'historique' => (int) env('DONALDE_HISTORIQUE', 20),
    ],

    /*
    | Voix : ElevenLabs (voix clonée à partir de resources/voix/donalde-reference.mp3).
    | Sans clé, l'application utilise la voix française du navigateur.
    */
    'voix' => [
        'cle_api' => env('ELEVENLABS_API_KEY'),
        'voix_id' => env('ELEVENLABS_VOICE_ID'),
        'modele' => env('ELEVENLABS_MODEL', 'eleven_multilingual_v2'),
        'vitesse' => (float) env('ELEVENLABS_SPEED', 1.00),
    ],
];

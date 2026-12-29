<?php

/*
| Accès de Donalde à TaskFlow, réglé dans le .env de TaskFlow. Le jeton n'y est pas :
| seule son empreinte est gardée. Sans empreinte, l'accès est fermé.
*/

$liste = fn (string $texte): array => array_values(array_filter(array_map('trim', explode(',', $texte))));

return [
    'empreinte' => env('DONALDE_JETON_SHA256'),
    // Jeton refusé après cette date (AAAA-MM-JJ). Obligatoire.
    'expire_le' => env('DONALDE_JETON_EXPIRE_LE'),
    // Numéro du compte au nom duquel Donalde agit.
    'utilisateur' => (int) env('DONALDE_COMPTE_ID', 0),
    // Ce que Donalde peut faire : lire, ecrire, message, supprimer.
    'droits' => $liste((string) env('DONALDE_DROITS', 'lire')),
    // Facultatif : adresses IP autorisées. Vide : toutes, avec le jeton.
    'ips' => $liste((string) env('DONALDE_IPS', '')),
];

<?php

/*
| Cache d'une version précédente.
|
| « php artisan optimize » fige la configuration, les adresses des pages et les
| événements dans bootstrap/cache. Après une mise en ligne, un cache oublié
| ferait tourner le nouveau code avec les adresses et les réglages d'avant :
| page en erreur 500, mémoire de base introuvable. Un cache plus ancien que le
| code ou que le .env est donc retiré ici, avant que Laravel ne le lise. Sans
| cache, tout marche, un peu moins vite : « php artisan optimize » le refait.
*/

return (static function (string $racine): bool {
    $caches = array_filter(array_merge(
        [$racine.'/bootstrap/cache/config.php', $racine.'/bootstrap/cache/events.php', $racine.'/bootstrap/cache/modules.php'],
        glob($racine.'/bootstrap/cache/routes-*.php') ?: [],
    ), is_file(...));
    if ($caches === []) {
        return false;
    }

    $sources = array_merge(
        // Le journal de git bouge à chaque « git pull » qui apporte quelque chose.
        [$racine.'/.git/logs/HEAD', $racine.'/.env', $racine.'/modules_statuses.json'],
        glob($racine.'/config/*.php') ?: [],
        glob($racine.'/routes/*.php') ?: [],
        glob($racine.'/Modules/*/config/*.php') ?: [],
        glob($racine.'/Modules/*/routes/*.php') ?: [],
    );
    $code = max(array_map(fn (string $fichier): int => (int) @filemtime($fichier), $sources));

    if (min(array_map(fn (string $fichier): int => (int) @filemtime($fichier), $caches)) >= $code) {
        return false;
    }

    foreach ($caches as $cache) {
        @unlink($cache);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($cache, true);
        }
    }

    return true;
})($racine ?? dirname(__DIR__));

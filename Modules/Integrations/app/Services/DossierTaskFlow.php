<?php

namespace Modules\Integrations\Services;

use Closure;

/**
 * Trouve le dossier de TASKFLOW, ou d'une autre application du cabinet, sur le serveur
 * de Donalde. Ne lit chez elle que la ligne APP_URL de son .env, pour comparer son adresse.
 */
class DossierTaskFlow
{
    private const PROFONDEUR = 4;

    private const DOSSIERS_MAX = 15000;

    private const IGNORES = ['vendor', 'node_modules', 'storage', 'mail', 'etc', 'logs', 'tmp', 'ssl', 'perl5', 'softaculous_backups', 'cache', 'lost+found'];

    /**
     * @param  ?list<string>  $racines  Par défaut : autour de Donalde et dans le dossier du compte
     * @param  ?Closure(string): bool  $reconnait  Par défaut : TASKFLOW
     * @return list<array{dossier: string, adresse: ?string}>
     */
    public function chercher(?array $racines = null, ?Closure $reconnait = null): array
    {
        $reconnait ??= self::estTaskFlow(...);
        $trouves = [];
        $vus = [];
        $file = array_map(fn (string $r): array => [$r, 0], $racines ?? $this->racines());

        while ($file !== [] && count($vus) < self::DOSSIERS_MAX) {
            [$dossier, $niveau] = array_shift($file);
            $reel = @realpath($dossier);
            if ($reel === false || isset($vus[$reel]) || ! @is_readable($reel)) {
                continue;
            }
            $vus[$reel] = true;

            if ($reconnait($reel)) {
                $trouves[] = ['dossier' => $reel, 'adresse' => $this->adresse($reel)];

                continue;
            }
            if ($niveau >= self::PROFONDEUR || $reel === base_path()) {
                continue;
            }

            foreach (@scandir($reel) ?: [] as $nom) {
                if ($nom[0] !== '.' && ! in_array($nom, self::IGNORES, true) && @is_dir("{$reel}/{$nom}") && ! @is_link("{$reel}/{$nom}")) {
                    $file[] = ["{$reel}/{$nom}", $niveau + 1];
                }
            }
        }

        return $trouves;
    }

    public static function estTaskFlow(string $dossier): bool
    {
        foreach (['artisan', 'vendor/autoload.php', 'app/Models/Task.php', 'app/Models/UserChat.php', 'app/Models/TaskboardColumn.php'] as $fichier) {
            if (! @is_file("{$dossier}/{$fichier}")) {
                return false;
            }
        }

        return true;
    }

    public static function memeSite(?string $une, ?string $autre): bool
    {
        $hote = fn (?string $a): string => preg_replace('/^www\./', '', strtolower((string) parse_url((string) $a, PHP_URL_HOST)));

        return $hote($une) !== '' && $hote($une) === $hote($autre);
    }

    /**
     * @return list<string>
     */
    private function racines(): array
    {
        $maison = rtrim((string) getenv('HOME'), '/');
        $racines = [dirname(base_path()), dirname(base_path(), 2)];
        if ($maison !== '' && $maison !== '/root') {
            $racines[] = $maison;
        }

        // Jamais la racine du serveur ni le dossier de tous les comptes.
        return array_values(array_unique(array_filter($racines, fn (string $r): bool => substr_count($r, '/') >= 2)));
    }

    public function adresse(string $dossier): ?string
    {
        foreach (@file("{$dossier}/.env", FILE_IGNORE_NEW_LINES) ?: [] as $ligne) {
            if (preg_match('/^\s*APP_URL\s*=\s*["\']?(https?:\/\/[^"\'\s#]+)/', $ligne, $trouve) === 1) {
                return rtrim($trouve[1], '/');
            }
        }

        return null;
    }
}

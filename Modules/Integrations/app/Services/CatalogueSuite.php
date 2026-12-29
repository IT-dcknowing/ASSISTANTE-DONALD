<?php

namespace Modules\Integrations\Services;

/**
 * Applications du cabinet reliées par leur dossier (suite/catalogue.php) : ce que
 * Donalde y lit, y prépare, et ce qu'elle n'y fait jamais.
 */
class CatalogueSuite
{
    /** @var ?array<string, array<string, mixed>> */
    private static ?array $applications = null;

    /**
     * @return array<string, array<string, mixed>>
     */
    public function toutes(): array
    {
        return self::$applications ??= require dirname(__DIR__, 2).'/suite/catalogue.php';
    }

    /**
     * Par sa clé interne ou par son nom : « selflow », « SelFlow », « GP Flow »…
     *
     * @return ?array<string, mixed> L'entrée du catalogue, avec sa clé
     */
    public function trouver(string $nom): ?array
    {
        $simple = fn (string $texte): string => (string) preg_replace('/[^a-z]/', '', strtolower($texte));
        foreach ($this->toutes() as $cle => $application) {
            if (in_array($simple($nom), [$cle, $application['commande']], true)) {
                return ['cle' => $cle] + $application;
            }
        }

        return null;
    }

    /**
     * Fiches de la page « Applications reliées », TASKFLOW compris.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fiches(): array
    {
        return ['taskflow' => require dirname(__DIR__, 2).'/taskflow/fiche.php'] + $this->toutes();
    }

    /**
     * @param  array<string, mixed>  $application
     */
    public static function estSonDossier(array $application, string $dossier): bool
    {
        return self::fichiersManquants($application, $dossier) === [];
    }

    /**
     * @param  array<string, mixed>  $application
     * @return list<string>
     */
    public static function fichiersManquants(array $application, string $dossier): array
    {
        return array_values(array_filter(
            ['artisan', 'vendor/autoload.php', 'bootstrap/app.php', ...$application['reperes']],
            fn (string $fichier): bool => ! @is_file("{$dossier}/{$fichier}"),
        ));
    }

    /**
     * Le pont refait ce contrôle : celui-ci évite seulement une question inutile.
     *
     * @param  array<string, mixed>  $application
     */
    public static function accepte(array $application, string $methode, string $chemin): bool
    {
        return in_array($chemin, ['/api/donald/me', '/api/donald/capabilities'], true) || self::explication($application, $methode, $chemin) !== null;
    }

    /**
     * @param  array<string, mixed>  $application
     */
    public static function explication(array $application, string $methode, string $chemin): ?string
    {
        foreach ($application['routes'] as [$m, $modele, , , $explication]) {
            if ($m === $methode && preg_match('#^/api/donald/'.str_replace('\{id\}', '[\w-]+', preg_quote($modele, '#')).'$#D', $chemin) === 1) {
                return $explication;
            }
        }

        return null;
    }

    /**
     * Mode d'emploi pour Claude, seulement pour les applications reliées par leur dossier.
     *
     * @param  callable(string): bool  $estReliee
     */
    public function modeDEmploi(callable $estReliee): string
    {
        $parties = [];
        foreach ($this->toutes() as $cle => $application) {
            if (! $estReliee($cle)) {
                continue;
            }
            $droits = array_map(trim(...), explode(',', (string) config("integrations.ponts.{$cle}.droits")));
            $lignes = array_map(
                fn (array $r): string => "{$r[0]} /api/donald/{$r[1]} : {$r[4]}",
                array_filter($application['routes'], fn (array $r): bool => in_array($r[2], $droits, true)),
            );
            $parties[] = "{$application['nom']} (seules adresses acceptées ; entreprise : {$application['entreprise']})\n".implode("\n", $lignes)
                ."\nImpossible depuis Donalde : ".implode(' ', $application['jamais']);
        }

        return implode("\n\n", $parties);
    }
}

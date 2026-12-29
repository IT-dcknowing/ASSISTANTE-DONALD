<?php

namespace Modules\Integrations\Services;

use Illuminate\Support\Str;

/**
 * Retrouve un collaborateur de TASKFLOW d'après le nom que la personne a dit.
 */
trait ChercheCollaborateur
{
    /**
     * Le nom complet l'emporte sur un prénom partagé ; « moi » est le compte relié.
     *
     * @param  list<array{id: int, nom: string, actif: bool, soi: bool}>  $employes
     * @return list<array{id: int, nom: string, actif: bool, soi: bool}>
     */
    private function chercherCollaborateur(string $nom, array $employes): array
    {
        $employes = array_values(array_filter($employes, fn (array $e): bool => $e['actif']));
        $cle = fn (string $texte): string => Str::squish((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($texte))));
        $mots = array_filter(explode(' ', $cle($nom)));
        if ($mots === []) {
            return [];
        }

        if (in_array(implode(' ', $mots), ['moi', 'moi meme', 'me'], true)) {
            return array_values(array_filter($employes, fn (array $e): bool => $e['soi']));
        }

        $proches = array_values(array_filter($employes, fn (array $e): bool => array_diff($mots, explode(' ', $cle($e['nom']))) === []));
        $exacts = array_values(array_filter($proches, fn (array $e): bool => count(explode(' ', $cle($e['nom']))) === count($mots)));

        return $exacts !== [] ? $exacts : $proches;
    }
}

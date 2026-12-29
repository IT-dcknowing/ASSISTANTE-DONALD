<?php

namespace Modules\Integrations\Contracts;

/**
 * Décide quoi écrire dans quelles cases, à partir de la demande et de rien d'autre.
 */
interface Remplisseur
{
    public function estDisponible(): bool;

    /**
     * @param  string  $classeur  Le classeur en texte, case par case
     * @param  string  $demande  Ce que la personne a écrit
     * @param  string  $donnees  Valeurs fournies, avec leur origine
     * @return ?array{ecritures: list<array{feuille: string, cellule: string, libelle: string, type: string, valeur: string, origine: string, extrait: string}>, vides: list<array{feuille: string, cellule: string, libelle: string, raison: string}>}
     */
    public function proposer(string $classeur, string $demande, string $donnees): ?array;
}

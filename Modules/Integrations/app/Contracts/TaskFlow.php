<?php

namespace Modules\Integrations\Contracts;

/**
 * Connecteur TASKFLOW (gestion complète des tâches et dossiers du cabinet,
 * hors espace super administrateur).
 */
interface TaskFlow
{
    public function estConfigure(): bool;

    /**
     * @return list<array<string, mixed>>
     */
    public function tachesOuvertes(?string $recherche = null): array;

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    public function creerTache(array $donnees): array;

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    public function modifierTache(int|string $id, array $donnees): array;

    /**
     * @return array<string, mixed>
     */
    public function tache(int|string $id): array;

    public function supprimerTache(int|string $id): bool;
}

<?php

namespace Modules\Travaux\Contracts;

/**
 * Agent capable de mener un travail long en autonomie (bac à sable avec
 * Python et bash, lecture de fichiers, rendu Word/Excel/PowerPoint/PDF,
 * recherche web). Implémentation : Claude Managed Agents.
 *
 * Les événements sont renvoyés sous une forme simple, indépendante du SDK.
 *
 * @phpstan-type Evenement array{id: string, type: string, date: string, texte?: string, nom?: string, entree?: array<string, mixed>, arret?: string, permission?: ?string, erreur?: string}
 */
interface MoteurAgent
{
    public function estDisponible(): bool;

    /**
     * Dépose un fichier pour la session et renvoie son identifiant distant.
     */
    public function deposer(string $contenu, string $nom, string $mime): string;

    /**
     * Ouvre une session de travail et lui transmet la consigne.
     *
     * @param  array<string, string>  $fichiers  identifiant distant => nom du fichier dans le bac à sable
     */
    public function demarrer(string $titre, string $consigne, array $fichiers, bool $rechercheWeb, ?int $budgetCentimes): string;

    /**
     * Événements survenus depuis la date donnée (incluse), dans l'ordre.
     *
     * @return list<Evenement>
     */
    public function evenements(string $session, ?string $depuis): array;

    /**
     * @param  array<string, mixed>  $resultat
     */
    public function repondreOutil(string $session, string $evenement, array $resultat, bool $erreur): void;

    public function refuserOutil(string $session, string $evenement, string $motif): void;

    public function interrompre(string $session): void;

    /**
     * Supprime chez Anthropic la session d'un travail et ses fichiers.
     *
     * @param  list<string>  $fichiers  fichiers déposés pour ce travail
     */
    public function oublier(string $session, array $fichiers): void;

    /**
     * Fichiers écrits par l'agent dans son dossier de sortie.
     *
     * @return list<array{id: string, nom: string, mime: string, taille: int}>
     */
    public function fichiersProduits(string $session): array;

    public function telecharger(string $fichier): string;

    /**
     * Coût cumulé de la session au prix public, en cents de dollar.
     */
    public function cout(string $session): ?int;
}

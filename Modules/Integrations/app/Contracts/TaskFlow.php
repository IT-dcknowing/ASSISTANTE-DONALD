<?php

namespace Modules\Integrations\Contracts;

/**
 * Connecteur TASKFLOW (tâches et collaborateurs du cabinet, hors espace super
 * administrateur). Contrat commun : /api/donald/… (docs/GUIDE-API-APPLICATIONS-FLOW.md).
 *
 * « soi » : le compte TASKFLOW au nom duquel Donalde agit.
 *
 * @phpstan-type Personne array{id: int, nom: string, email: ?string, service: ?string, actif: bool, soi: bool}
 * @phpstan-type Tache array{id: int, titre: string, statut: string, statut_libelle: ?string, priorite: ?string, debut: ?string, echeance: ?string, terminee_le: ?string, creee_le: ?string, client: ?string, projet: ?string, responsables: list<array{id: int, nom: string}>}
 */
interface TaskFlow
{
    public const MESSAGE_LECTURE_SEULE = 'TASKFLOW est relié en lecture seule : je peux consulter les tâches et l’équipe, mais ni créer, ni modifier, ni supprimer, ni écrire à quelqu’un. Rien n’a été fait. C’est à faire dans TASKFLOW, ou en y installant l’accès complet.';

    public function estConfigure(): bool;

    /**
     * Vrai quand TASKFLOW est lu directement dans sa base : aucune écriture possible.
     */
    public function lectureSeule(): bool;

    /**
     * Faux quand ce programme ne peut pas joindre TASKFLOW alors que la ligne de
     * commande le peut (hébergeur qui interdit au site de lancer un programme).
     */
    public function joignableIci(): bool;

    /**
     * @return list<Tache>
     */
    public function tachesOuvertes(?string $recherche = null): array;

    /**
     * Tâches encore ouvertes, plus celles terminées entre les deux dates.
     *
     * @return array{taches: list<Tache>, complet: bool}
     */
    public function tachesDeLaPeriode(string $du, string $au): array;

    /**
     * @return list<Personne>
     */
    public function employes(): array;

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

    /**
     * Une tâche au même format que les listes, même terminée.
     *
     * @return Tache
     */
    public function lire(int $id): array;

    public function supprimerTache(int|string $id): bool;

    /**
     * Message interne à un collaborateur, dans la messagerie de TASKFLOW.
     */
    public function ecrireA(int $employeId, string $message): void;
}

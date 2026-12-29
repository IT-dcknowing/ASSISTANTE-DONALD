<?php

namespace Modules\Assistant\Support;

/**
 * Réponse de Donalde : le texte et la trace des actions effectuées.
 */
final class Reponse
{
    /**
     * @param  list<array{outil: string, resume: ?string, ok: bool, boutons: list<array{libelle: string, url: string}>, lien: ?string, a_valider?: bool, reference?: ?int}>  $actions
     * @param  list<array{nom: string, chemin: string, mime: string, taille: int}>  $fichiers  Fichiers produits, à remettre avec la réponse
     * @param  ?array{lignes: list<array{type: 'pensee'|'geste', texte: string}>, secondes: int}  $reflexion  Ce qu'on peut rouvrir de sa réflexion
     */
    public function __construct(
        public readonly string $texte,
        public readonly array $actions = [],
        public readonly ?int $jetonsEntree = null,
        public readonly ?int $jetonsSortie = null,
        public readonly array $fichiers = [],
        public readonly ?array $reflexion = null,
    ) {}
}

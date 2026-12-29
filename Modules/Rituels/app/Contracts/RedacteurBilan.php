<?php

namespace Modules\Rituels\Contracts;

/**
 * Met en mots ce qui s'est dit dans les mails d'un mois. Il lit les résumés de
 * messages venus de tiers : il n'a accès à aucun outil, et les chiffres du
 * bilan ne viennent jamais de lui.
 */
interface RedacteurBilan
{
    public function estDisponible(): bool;

    /**
     * @param  list<array{date: string, expediteur: string, sujet: string, resume: string, suivi: string}>  $messages
     * @return ?array{synthese: string, sujets: list<array{titre: string, dit: string, etat: string}>}
     */
    public function rediger(string $periode, array $messages): ?array;
}

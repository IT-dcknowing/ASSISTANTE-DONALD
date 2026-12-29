<?php

namespace Modules\Rituels\Contracts;

/**
 * Met en mots un mois entier : ce qui a été fait, et ce qui s'est dit dans les
 * mails. Il lit des titres et des résumés venus en partie de tiers : il n'a accès à aucun outil, et les chiffres du
 * bilan ne viennent jamais de lui.
 */
interface RedacteurBilan
{
    public function estDisponible(): bool;

    /**
     * @param  list<array{date: string, expediteur: string, sujet: string, resume: string, suivi: string}>  $messages
     * @param  list<string>  $faits  ce qui est enregistré dans l'application, une ligne par fait
     * @return ?array{synthese: string, sujets: list<array{titre: string, dit: string, etat: string}>}
     */
    public function rediger(string $periode, array $messages, array $faits = []): ?array;
}

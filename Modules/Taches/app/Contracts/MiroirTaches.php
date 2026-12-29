<?php

namespace Modules\Taches\Contracts;

use Modules\Taches\Models\Tache;

/**
 * Copie des tâches du cabinet dans l'application de l'équipe (TASKFLOW). Les
 * créations, modifications et suppressions sont suivies d'elles-mêmes, d'où
 * qu'elles viennent ; ce contrat sert à confier, à envoyer tout de suite et à
 * dire où en est une tâche.
 */
interface MiroirTaches
{
    /**
     * Les noms cités désignent-ils chacun un seul collaborateur ? Sans liaison
     * active, les noms sont gardés et contrôlés à l'envoi.
     *
     * @param  list<string>  $noms
     * @return array{ok: bool, erreur?: string, collaborateurs?: list<string>}
     */
    public function verifier(array $noms): array;

    /**
     * Fixe à qui la tâche est confiée et si elle part dans TASKFLOW.
     *
     * @param  ?list<string>  $noms  Null : inchangé
     * @param  ?bool  $copier  Vrai : demandé expressément ; faux : à garder dans Donalde ; null : selon le pôle
     */
    public function confier(Tache $tache, ?array $noms = null, ?bool $copier = null): void;

    /**
     * Envoie tout de suite ce qui attend pour cette tâche ; sinon, cela part dans la
     * minute. Rend une phrase pour la personne, ou null si la tâche reste dans Donalde.
     */
    public function envoyer(Tache $tache): ?string;

    /**
     * Où en est la tâche dans TASKFLOW, pour l'écran ; null si elle n'y va pas.
     *
     * @return array{phrase: string, relie: bool, responsables: list<string>, lien: ?string}|null
     */
    public function etat(Tache $tache): ?array;
}

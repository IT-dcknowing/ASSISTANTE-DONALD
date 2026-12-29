<?php

namespace Modules\PlanDeMatch\Outils;

use Illuminate\Database\Eloquent\Builder;
use Modules\PlanDeMatch\Models\Objectif;

/**
 * @extends SupprimerElementPlan<Objectif>
 */
class SupprimerObjectif extends SupprimerElementPlan
{
    public function description(): string
    {
        return 'Supprime un ou plusieurs objectifs du plan de match (identifiants obtenus via consulter_plan) ; leurs projets restent. L’outil agit aussitôt si l’ordre désigne clairement l’élément, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['objectif', 'objectifs'];
    }

    protected function requete(): Builder
    {
        return Objectif::query();
    }
}

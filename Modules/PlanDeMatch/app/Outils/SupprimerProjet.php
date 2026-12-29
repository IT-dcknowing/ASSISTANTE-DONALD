<?php

namespace Modules\PlanDeMatch\Outils;

use Illuminate\Database\Eloquent\Builder;
use Modules\PlanDeMatch\Models\Projet;

/**
 * @extends SupprimerElementPlan<Projet>
 */
class SupprimerProjet extends SupprimerElementPlan
{
    public function description(): string
    {
        return 'Supprime un ou plusieurs projets du plan de match, avec leur historique (identifiants obtenus via consulter_plan). Pour un projet fini ou abandonné, préfère enregistrer_element_plan avec l’état voulu. L’outil agit aussitôt si l’ordre désigne clairement l’élément, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['projet', 'projets'];
    }

    protected function requete(): Builder
    {
        return Projet::query();
    }
}

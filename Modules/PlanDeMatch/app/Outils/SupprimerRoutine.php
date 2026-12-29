<?php

namespace Modules\PlanDeMatch\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\PlanDeMatch\Models\Routine;

/**
 * @extends SupprimerElementPlan<Routine>
 */
class SupprimerRoutine extends SupprimerElementPlan
{
    public function description(): string
    {
        return 'Supprime une ou plusieurs routines du plan de match, avec tous leurs pointages (identifiants obtenus via consulter_plan). Pour une pause, préfère enregistrer_element_plan avec l’état « suspendue ». L’outil agit aussitôt si l’ordre désigne clairement l’élément, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['routine', 'routines', 'habitude'];
    }

    protected function requete(): Builder
    {
        return Routine::query()->withCount('pointages');
    }

    protected function decrire(Model $element): string
    {
        return parent::decrire($element).($element->pointages_count ? " avec {$element->pointages_count} jour(s) pointé(s)" : '');
    }

    protected function toujoursMontrer(Model $element): bool
    {
        return $element->pointages_count > 0;
    }
}

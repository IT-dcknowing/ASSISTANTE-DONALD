<?php

namespace Modules\PlanDeMatch\Outils;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\OutilControle;
use Modules\PlanDeMatch\Models\Objectif;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;

/**
 * @template TElement of Objectif|Projet|Routine
 *
 * @extends OutilControle<TElement>
 */
abstract class SupprimerElementPlan extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_'.$this->noms()[0];
    }

    protected function titre(Model $element): string
    {
        return $element->intitule;
    }

    protected function journal(): string
    {
        return $this->noms()[0].'.supprime';
    }

    protected function agir(Model $element): void
    {
        $element->changements()->delete();
        $element->delete();
    }
}

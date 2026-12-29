<?php

namespace Modules\Rituels\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\OutilControle;
use Modules\Rituels\Models\Rapport;

/**
 * @extends OutilControle<Rapport>
 */
class SupprimerRapport extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_rapport';
    }

    public function description(): string
    {
        return 'Supprime un ou plusieurs briefings, relances ou rapports passés (identifiants obtenus via lire_rapports). L’outil agit aussitôt si l’ordre désigne clairement le rapport, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['rapport', 'rapports', 'briefing', 'relance', 'préparation'];
    }

    protected function requete(): Builder
    {
        return Rapport::query();
    }

    protected function titre(Model $element): string
    {
        return $element->titre;
    }

    protected function journal(): string
    {
        return 'rapport.supprime';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

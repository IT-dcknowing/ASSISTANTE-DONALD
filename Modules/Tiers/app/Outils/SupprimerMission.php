<?php

namespace Modules\Tiers\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\OutilControle;
use Modules\Tiers\Models\Mission;

/**
 * @extends OutilControle<Mission>
 */
class SupprimerMission extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_mission';
    }

    public function description(): string
    {
        return 'Supprime définitivement une ou plusieurs missions (identifiants obtenus via rechercher_tiers ou echeances_missions). Appelle dès que la suppression est demandée : l’outil agit aussitôt si l’ordre désigne clairement la mission, sinon il renvoie ce qu’il faut faire confirmer. Pour une mission achevée, préfère enregistrer_mission avec le statut « terminee ».';
    }

    protected function noms(): array
    {
        return ['mission', 'missions'];
    }

    protected function requete(): Builder
    {
        return Mission::query()->with('tiers:id,raison_sociale,sigle');
    }

    protected function titre(Model $element): string
    {
        return $element->titre();
    }

    protected function reperes(Model $element): string
    {
        return "{$element->titre()} {$element->type->libelle()} {$element->tiers->nomAffiche()} {$element->exercice}";
    }

    protected function decrire(Model $element): string
    {
        return "mission « {$element->titre()} » de {$element->tiers->nomAffiche()}";
    }

    protected function journal(): string
    {
        return 'mission.supprimee';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

<?php

namespace Modules\Tiers\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\OutilControle;
use Modules\Tiers\Models\Interaction;
use Modules\Tiers\Models\Tiers;

/**
 * @extends OutilControle<Interaction>
 */
class SupprimerInteraction extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_interaction';
    }

    public function description(): string
    {
        return 'Supprime un ou plusieurs échanges notés dans l’historique d’un client (identifiants renvoyés par rechercher_tiers, dernieres_interactions). L’outil agit aussitôt si l’ordre désigne clairement l’échange, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['échange', 'échanges', 'interaction', 'historique'];
    }

    protected function requete(): Builder
    {
        return Interaction::query()->with('tiers:id,raison_sociale,sigle');
    }

    protected function titre(Model $element): string
    {
        return $element->resume;
    }

    protected function reperes(Model $element): string
    {
        return "{$element->resume} ".(Tiers::NATURES[$element->nature] ?? '').' '.$element->tiers->nomAffiche().' '.$element->date->translatedFormat('l j F');
    }

    protected function decrire(Model $element): string
    {
        return mb_strtolower(Tiers::NATURES[$element->nature] ?? 'échange').' du '.$element->date->format('d/m/Y').' avec '.$element->tiers->nomAffiche()." : « {$element->resume} »";
    }

    protected function journal(): string
    {
        return 'tiers.echange_supprime';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

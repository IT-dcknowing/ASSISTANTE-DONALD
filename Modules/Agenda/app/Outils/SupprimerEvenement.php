<?php

namespace Modules\Agenda\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Support\OutilControle;

/**
 * @extends OutilControle<Evenement>
 */
class SupprimerEvenement extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_evenement';
    }

    public function description(): string
    {
        return 'Supprime (annule) un ou plusieurs rendez-vous de l’agenda (identifiants obtenus via lister_agenda). Appelle dès que la suppression est demandée : l’outil agit aussitôt si l’ordre désigne clairement le rendez-vous, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['rendez-vous', 'rdv', 'événement', 'créneau', 'réunion', 'agenda'];
    }

    protected function requete(): Builder
    {
        return Evenement::query();
    }

    /**
     * Un rendez-vous passé ne gêne pas la désignation de celui qui vient.
     */
    protected function candidatsParmi(): Builder
    {
        return $this->requete()->where('debut_at', '>=', today());
    }

    protected function titre(Model $element): string
    {
        return $element->titre;
    }

    protected function reperes(Model $element): string
    {
        $debut = $element->debut_at;
        $jour = match (true) {
            $debut->isToday() => ' aujourd’hui',
            $debut->isTomorrow() => ' demain',
            default => '',
        };

        return "{$element->titre} {$element->lieu} ".$debut->translatedFormat('l j F').$jour
            .($element->toute_journee ? '' : ' '.$debut->format('G\h').((int) $debut->format('i') === 0 ? ' '.$debut->format('H\h').' '.$debut->format('G\h00').' heures '.$debut->format('G') : $debut->format('i').' '.$debut->format('H\hi')));
    }

    protected function decrire(Model $element): string
    {
        return "rendez-vous « {$element->titre} » du ".$element->debut_at->translatedFormat($element->toute_journee ? 'l j F' : 'l j F à H\hi');
    }

    protected function journal(): string
    {
        return 'evenement.supprime';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

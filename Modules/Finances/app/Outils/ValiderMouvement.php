<?php

namespace Modules\Finances\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Finances\Models\Mouvement;

/**
 * Validation d'un mouvement proposé : c'est la personne qui valide, par un
 * ordre ou un « oui » écrit dans la discussion et relu par le serveur.
 */
class ValiderMouvement extends SupprimerMouvement
{
    public function nom(): string
    {
        return 'valider_mouvement';
    }

    public function description(): string
    {
        return 'Valide un ou plusieurs mouvements « à valider » (identifiants obtenus via lister_mouvements ou proposer_mouvement) quand l’utilisateur le demande : ils entrent alors dans les soldes. L’outil agit aussitôt si l’ordre désigne clairement le mouvement, sinon il renvoie ce qu’il faut faire confirmer. Ne l’appelle jamais de ta propre initiative.';
    }

    protected function action(): string
    {
        return 'valider';
    }

    protected function candidatsParmi(): Builder
    {
        return parent::candidatsParmi()->where('valide', false);
    }

    protected function empechement(Model $element): ?string
    {
        return $element->valide ? 'Déjà validé : '.$element->enClair().'.' : null;
    }

    protected function journal(): string
    {
        return 'mouvement.valide';
    }

    /**
     * @param  Mouvement  $element
     */
    protected function agir(Model $element): void
    {
        $element->valider();
    }
}

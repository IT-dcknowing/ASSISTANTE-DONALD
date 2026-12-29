<?php

namespace Modules\Finances\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\Fcfa;
use Modules\Core\Support\OutilControle;
use Modules\Finances\Models\Mouvement;

/**
 * @extends OutilControle<Mouvement>
 */
class SupprimerMouvement extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_mouvement';
    }

    public function description(): string
    {
        return 'Supprime un ou plusieurs mouvements de trésorerie (identifiants obtenus via lister_mouvements) ; pour un transfert, les deux côtés partent ensemble. Appelle dès que la suppression est demandée : l’outil agit aussitôt si l’ordre désigne clairement le mouvement, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['mouvement', 'mouvements', 'dépense', 'recette', 'encaissement', 'décaissement', 'transfert', 'paiement', 'opération'];
    }

    protected function requete(): Builder
    {
        return Mouvement::query()->with('compte');
    }

    protected function titre(Model $element): string
    {
        // Sans la date, dont le jour se confondrait avec un montant.
        return implode(' ', array_filter([$element->transfert ? 'transfert' : $element->sens->libelle(), Fcfa::format($element->montant), $element->poste, $element->tiers]));
    }

    protected function identite(Model $element): string
    {
        return $element->transfert ?? (string) $element->id;
    }

    protected function reperes(Model $element): string
    {
        return $element->enClair().' francs CFA F '.$element->compte->type.' '.$element->compte->perimetre;
    }

    protected function decrire(Model $element): string
    {
        return $element->enClair();
    }

    protected function journal(): string
    {
        return 'mouvement.supprime';
    }

    protected function agir(Model $element): void
    {
        $element->retirer();
    }
}

<?php

namespace Modules\Finances\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\Fcfa;
use Modules\Core\Support\OutilControle;
use Modules\Finances\Models\PaiementRecurrent;

/**
 * @extends OutilControle<PaiementRecurrent>
 */
class SupprimerPaiementRecurrent extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_paiement_recurrent';
    }

    public function description(): string
    {
        return 'Supprime une ou plusieurs échéances récurrentes (identifiants obtenus via gerer_paiement_recurrent, action lister) ; les mouvements déjà enregistrés restent. L’outil agit aussitôt si l’ordre désigne clairement l’échéance, sinon il renvoie ce qu’il faut faire confirmer. Pour une simple pause, préfère gerer_paiement_recurrent avec actif à faux.';
    }

    protected function noms(): array
    {
        return ['échéance récurrente', 'paiement récurrent', 'échéance', 'paiement', 'rappel', 'facture'];
    }

    protected function requete(): Builder
    {
        return PaiementRecurrent::query();
    }

    protected function titre(Model $element): string
    {
        return $element->libelle;
    }

    protected function reperes(Model $element): string
    {
        return "{$element->libelle} {$element->frequence} ".Fcfa::format($element->montant);
    }

    protected function decrire(Model $element): string
    {
        return "échéance récurrente « {$element->libelle} » (".Fcfa::format($element->montant).", {$element->frequence})";
    }

    protected function journal(): string
    {
        return 'paiement.supprime';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

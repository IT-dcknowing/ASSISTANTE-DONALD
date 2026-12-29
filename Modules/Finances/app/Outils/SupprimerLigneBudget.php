<?php

namespace Modules\Finances\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\Fcfa;
use Modules\Core\Support\OutilControle;
use Modules\Finances\Models\LigneBudget;

/**
 * @extends OutilControle<LigneBudget>
 */
class SupprimerLigneBudget extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_ligne_budget';
    }

    public function description(): string
    {
        return 'Retire une ou plusieurs prévisions du budget (identifiants obtenus via gerer_budget, action consulter) ; les mouvements réels restent. L’outil agit aussitôt si l’ordre désigne clairement la prévision, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['prévision', 'prévisions', 'ligne', 'budget', 'poste'];
    }

    protected function requete(): Builder
    {
        return LigneBudget::query();
    }

    protected function titre(Model $element): string
    {
        return $element->poste;
    }

    protected function reperes(Model $element): string
    {
        return "{$element->poste} {$element->perimetre} ".today()->setDate($element->annee, $element->mois, 1)->translatedFormat('F Y');
    }

    protected function decrire(Model $element): string
    {
        return "prévision « {$element->poste} » ({$element->perimetre}, {$element->mois}/{$element->annee}, ".Fcfa::format($element->montant_prevu).')';
    }

    protected function journal(): string
    {
        return 'budget.ligne_supprimee';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

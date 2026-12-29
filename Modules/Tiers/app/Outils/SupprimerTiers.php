<?php

namespace Modules\Tiers\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\OutilControle;
use Modules\Tiers\Models\Tiers;

/**
 * @extends OutilControle<Tiers>
 */
class SupprimerTiers extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_tiers';
    }

    public function description(): string
    {
        return 'Supprime définitivement une ou plusieurs fiches client, fournisseur, prospect ou partenaire (identifiants obtenus via rechercher_tiers), avec leurs missions et leurs échanges. Appelle dès que la suppression est demandée : l’outil agit aussitôt si l’ordre désigne clairement une fiche vide, sinon il renvoie ce qu’il faut faire confirmer. Pour un client simplement inactif, propose plutôt enregistrer_tiers avec actif à faux.';
    }

    protected function noms(): array
    {
        return ['client', 'fournisseur', 'prospect', 'partenaire', 'fiche', 'entreprise', 'société'];
    }

    protected function requete(): Builder
    {
        return Tiers::query()->withCount(['missions', 'interactions']);
    }

    protected function titre(Model $element): string
    {
        return $element->raison_sociale;
    }

    protected function reperes(Model $element): string
    {
        return "{$element->raison_sociale} {$element->sigle} {$element->contact_nom} {$element->ville}";
    }

    protected function decrire(Model $element): string
    {
        $contenu = array_filter([
            $element->missions_count ? $element->missions_count.' mission(s)' : null,
            $element->interactions_count ? $element->interactions_count.' échange(s) noté(s)' : null,
        ]);

        return mb_strtolower($element->type->libelle())." « {$element->nomAffiche()} »".($contenu === [] ? '' : ' avec '.implode(' et ', $contenu));
    }

    protected function toujoursMontrer(Model $element): bool
    {
        return $element->missions_count + $element->interactions_count > 0;
    }

    protected function journal(): string
    {
        return 'tiers.supprime';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

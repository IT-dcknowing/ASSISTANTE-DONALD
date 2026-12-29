<?php

namespace Modules\Travaux\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Events\FichiersBientotEffaces;
use Modules\Core\Events\FichiersEffaces;
use Modules\Core\Support\OutilControle;
use Modules\Travaux\Models\Travail;

/**
 * Les fichiers produits partent avec le travail : il est toujours montré avant.
 *
 * @extends OutilControle<Travail>
 */
class SupprimerTravail extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_travail';
    }

    public function description(): string
    {
        return 'Supprime définitivement un ou plusieurs travaux de fond terminés, avec les fichiers déposés et produits (identifiants obtenus via suivre_travaux). Appelle dès que la suppression est demandée : l’outil renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['travail', 'travaux'];
    }

    protected function requete(): Builder
    {
        return Travail::query()->withCount('fichiers');
    }

    protected function titre(Model $element): string
    {
        return $element->titre;
    }

    protected function decrire(Model $element): string
    {
        return parent::decrire($element).($element->fichiers_count ? " avec {$element->fichiers_count} fichier(s)" : '');
    }

    protected function toujoursMontrer(Model $element): bool
    {
        return true;
    }

    protected function empechement(Model $element): ?string
    {
        return $element->statut->estFini() ? null : "« {$element->titre} » est encore en cours : annule-le d’abord.";
    }

    protected function journal(): string
    {
        return 'travail.supprime';
    }

    protected function agir(Model $element): void
    {
        FichiersBientotEffaces::dispatch(FichiersBientotEffaces::TRAVAIL, $element->fichiers()->pluck('id')->all());
        Storage::disk('local')->deleteDirectory($element->dossier());
        $element->delete();
        FichiersEffaces::dispatch();
    }
}

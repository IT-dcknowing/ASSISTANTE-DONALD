<?php

namespace Modules\Taches\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Support\OutilControle;
use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Models\Tache;

/**
 * @extends OutilControle<Tache>
 */
class SupprimerTache extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_tache';
    }

    public function description(): string
    {
        return 'Supprime une ou plusieurs tâches (identifiants obtenus via lister_taches). Appelle dès que la suppression est demandée : l’outil agit aussitôt si l’ordre désigne clairement la tâche, sinon il renvoie ce qu’il faut faire confirmer. Une tâche supprimée par erreur se récupère avec restaurer_tache. Pour une tâche simplement terminée ou abandonnée, préfère mettre_a_jour_tache.';
    }

    /**
     * La suppression elle-même est contrôlée par le parent ; TaskFlow suit une fois qu'elle est faite.
     */
    public function executer(array $parametres): array
    {
        $resultat = parent::executer($parametres);
        if ($resultat['ok'] !== true) {
            return $resultat;
        }

        $etats = Tache::onlyTrashed()->whereKey(array_map(intval(...), (array) ($parametres['ids'] ?? $parametres['id'] ?? [])))->get()
            ->map(fn (Tache $t): ?string => app(MiroirTaches::class)->envoyer($t))->filter()->unique();
        if ($etats->isNotEmpty()) {
            $resultat['resume'] .= ' '.$etats->join(' ');
        }

        return $resultat;
    }

    protected function noms(): array
    {
        return ['tâche', 'tâches'];
    }

    protected function requete(): Builder
    {
        return Tache::query();
    }

    protected function titre(Model $element): string
    {
        return $element->titre;
    }

    protected function reperes(Model $element): string
    {
        return "{$element->titre} {$element->interlocuteur}";
    }

    protected function decrire(Model $element): string
    {
        return parent::decrire($element).($element->echeance_at ? ' ('.$element->echeance_at->translatedFormat('j F').')' : '');
    }

    protected function journal(): string
    {
        return 'tache.supprimee';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}

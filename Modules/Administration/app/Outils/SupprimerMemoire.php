<?php

namespace Modules\Administration\Outils;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Services\DepotMemoire;
use Modules\Core\Support\Accords;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\OutilControle;

/**
 * @extends OutilControle<MemoireEntree>
 */
class SupprimerMemoire extends OutilControle
{
    public function __construct(ContexteOutils $contexte, Accords $accords, private DepotMemoire $depot)
    {
        parent::__construct($contexte, $accords);
    }

    public function nom(): string
    {
        return 'supprimer_memoire';
    }

    public function description(): string
    {
        return 'Efface une ou plusieurs entrées de la mémoire (« oublie que… »), avec le champ id renvoyé par consulter_memoire. L’outil agit aussitôt si l’ordre désigne clairement l’entrée, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function autorise(User $auteur): bool
    {
        return Gate::forUser($auteur)->allows('gerer-memoire');
    }

    protected function noms(): array
    {
        return ['entrée', 'entrées', 'mémoire', 'note', 'souvenir', 'information'];
    }

    protected function requete(): Builder
    {
        return MemoireEntree::query()->with('categorie');
    }

    protected function titre(Model $element): string
    {
        return $element->titre;
    }

    protected function reperes(Model $element): string
    {
        return "{$element->titre} {$element->identifiant} {$element->source} {$element->categorie->nom}";
    }

    protected function decrire(Model $element): string
    {
        return "entrée de mémoire « {$element->titre} » ({$element->categorie->nom})";
    }

    protected function journal(): string
    {
        return 'memoire.supprimee';
    }

    protected function agir(Model $element): void
    {
        $this->depot->supprimerFichierTxt($element);
        $element->delete();
    }
}

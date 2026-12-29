<?php

namespace Modules\Assistant\Outils;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Services\PiecesJointes;
use Modules\Core\Events\FichiersBientotEffaces;
use Modules\Core\Events\FichiersEffaces;
use Modules\Core\Support\Accords;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\OutilControle;

/**
 * @extends OutilControle<Conversation>
 */
class SupprimerDiscussion extends OutilControle
{
    public function __construct(ContexteOutils $contexte, Accords $accords, private PiecesJointes $pieces)
    {
        parent::__construct($contexte, $accords);
    }

    public function nom(): string
    {
        return 'supprimer_discussion';
    }

    public function description(): string
    {
        return 'Supprime définitivement une ou plusieurs discussions passées avec tous leurs messages et leurs fichiers, sauf ceux qui sont rangés dans un dossier de la gestion des documents (identifiants obtenus via gerer_discussions). Appelle dès que la suppression est demandée : l’outil renvoie ce qu’il faut faire confirmer. La discussion en cours se supprime à l’écran.';
    }

    protected function autorise(User $auteur): bool
    {
        return Gate::forUser($auteur)->allows('gerer-conversations');
    }

    protected function noms(): array
    {
        return ['discussion', 'discussions', 'conversation'];
    }

    protected function requete(): Builder
    {
        return Conversation::query()->withCount('messages');
    }

    protected function titre(Model $element): string
    {
        return (string) $element->titre;
    }

    protected function decrire(Model $element): string
    {
        return parent::decrire($element)." ({$element->messages_count} message(s))";
    }

    protected function toujoursMontrer(Model $element): bool
    {
        return true;
    }

    protected function empechement(Model $element): ?string
    {
        return $element->getKey() === $this->contexte->conversationId() ? 'La discussion en cours ne peut pas se supprimer elle-même : utilise le menu de la discussion.' : null;
    }

    protected function journal(): string
    {
        return 'conversation.supprimee';
    }

    protected function agir(Model $element): void
    {
        $messages = $element->messages()->whereNotNull('pieces')->get();
        FichiersBientotEffaces::dispatch(FichiersBientotEffaces::DISCUSSION, $messages->modelKeys());
        $element->delete();
        $this->pieces->effacer($messages);
        FichiersEffaces::dispatch();
    }
}

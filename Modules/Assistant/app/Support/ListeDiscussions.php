<?php

namespace Modules\Assistant\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\GroupeDiscussions;

/**
 * Discussions affichées à gauche : les groupes du compte, puis les récentes non rangées.
 */
class ListeDiscussions
{
    private const RECENTES = 30;

    /**
     * @return array{groupes: Collection<int, GroupeDiscussions>, recentes: Collection<int, Conversation>, ouverte: ?int}
     */
    public static function pour(User $utilisateur, ?int $ouverte): array
    {
        $groupes = GroupeDiscussions::query()->where('user_id', $utilisateur->id)
            ->with(['conversations' => fn ($q) => $q->visiblesPar($utilisateur)])
            ->orderBy('nom')->get();

        // Rangée dans le groupe d'un autre compte, une discussion reste ici dans les récentes.
        $recentes = Conversation::query()->visiblesPar($utilisateur)
            ->where(fn ($q) => $q->whereNull('groupe_id')->orWhereNotIn('groupe_id', $groupes->modelKeys()))
            ->latest('updated_at')->limit(self::RECENTES)->get();

        return compact('groupes', 'recentes', 'ouverte');
    }
}

<?php

namespace Modules\Courriels\Contracts;

use Illuminate\Support\Carbon;

/**
 * Boîte dont le dossier des messages envoyés est lisible (lecture seule,
 * en-têtes uniquement) : permet de savoir à quoi le propriétaire a répondu.
 */
interface BoiteAvecEnvoyes
{
    /**
     * En-têtes des messages envoyés plus récents que $dernierUid, ou depuis
     * $depuis au premier passage. Null si la boîte n'a pas de dossier reconnu.
     *
     * @return ?list<array{uid: int, entetes: string}>
     */
    public function releverEnvoyes(?int $dernierUid, Carbon $depuis, int $maximum): ?array;
}

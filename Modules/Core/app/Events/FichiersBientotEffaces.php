<?php

namespace Modules\Core\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Une discussion ou un travail va être supprimé, avec ses fichiers : ce qui doit être gardé se met de côté maintenant.
 */
final readonly class FichiersBientotEffaces
{
    use Dispatchable;

    /** Fichier Excel rempli sur ordre, effacé après sa durée de garde. */
    public const REMPLI = 'rempli';

    public const DISCUSSION = 'discussion';

    public const TRAVAIL = 'travail';

    /**
     * @param  self::*  $source
     * @param  list<int>  $ids  Messages de la discussion, ou fichiers du travail
     */
    public function __construct(public string $source, public array $ids) {}
}

<?php

namespace Modules\Core\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Des courriels, une discussion ou un travail viennent d'être supprimés avec leurs fichiers.
 */
final readonly class FichiersEffaces
{
    use Dispatchable;
}

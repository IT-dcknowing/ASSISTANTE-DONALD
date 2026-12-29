<?php

namespace Modules\Core\Contracts;

use Illuminate\Support\Carbon;
use Modules\Core\Support\RappelPrevu;

/**
 * Source qui connaît d'avance des rappels à heure fixe (rendez-vous, tâche
 * horodatée). L'application Android les programme elle-même : ils sonnent à
 * l'heure, même sans réseau. La clé est celle du point signalé par la veille,
 * pour ne pas prévenir deux fois.
 */
interface SourceDeRappels
{
    /**
     * @return iterable<RappelPrevu>
     */
    public function rappels(Carbon $jusqua): iterable;
}

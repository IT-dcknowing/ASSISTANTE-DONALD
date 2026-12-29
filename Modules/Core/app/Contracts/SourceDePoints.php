<?php

namespace Modules\Core\Contracts;

use Modules\Core\Support\PointAttention;
use Modules\Core\Support\Veilles;

/**
 * Ce qui, dans un module, demande l'attention du propriétaire (retard, demande
 * sans réponse, conflit…). Déclaré dans le registre {@see Veilles}, lu par le
 * suivi de Donalde : lecture seule, sans appel réseau.
 */
interface SourceDePoints
{
    /**
     * @return iterable<PointAttention>
     */
    public function points(): iterable;
}

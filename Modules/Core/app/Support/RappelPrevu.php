<?php

namespace Modules\Core\Support;

use Illuminate\Support\Carbon;

/**
 * Rappel à émettre à une heure connue d'avance.
 */
class RappelPrevu
{
    public function __construct(
        public readonly string $cle,
        public readonly Carbon $quand,
        public readonly string $titre,
        public readonly string $detail,
        public readonly string $discret,
        public readonly string $lien,
    ) {}
}

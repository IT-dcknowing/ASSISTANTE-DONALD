<?php

namespace Modules\Integrations\Services;

use RuntimeException;

/**
 * Liaison sans HTTP (pont ou base) refusée ou en panne. Le message est montré tel quel : il ne
 * contient ni adresse, ni nom d'utilisateur, ni requête.
 */
class LiaisonFlowImpossible extends RuntimeException {}

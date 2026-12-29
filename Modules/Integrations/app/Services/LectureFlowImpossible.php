<?php

namespace Modules\Integrations\Services;

use RuntimeException;

/**
 * Lecture directe refusée ou en panne. Le message est montré tel quel : il ne
 * contient ni adresse, ni nom d'utilisateur, ni requête.
 */
class LectureFlowImpossible extends RuntimeException {}

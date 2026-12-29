<?php

namespace Modules\Courriels\Exceptions;

use RuntimeException;

/**
 * Le serveur a répondu et refuse le mot de passe ou l'autorisation : réessayer
 * ne sert à rien, le propriétaire doit reconnecter la boîte.
 */
class AccesRefuse extends RuntimeException {}

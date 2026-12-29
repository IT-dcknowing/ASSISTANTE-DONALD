<?php

namespace Modules\Core\Support;

/**
 * Mots communs pour une liaison qui n'est pas encore prête (mail, WhatsApp,
 * application du cabinet…) : ce n'est pas une panne, il reste une étape.
 */
final class Configuration
{
    public const PAS_TERMINEE = 'Configuration pas terminée';
}

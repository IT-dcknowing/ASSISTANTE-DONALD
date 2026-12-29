<?php

namespace Modules\Integrations\Services;

use RuntimeException;

/**
 * Un collaborateur cité est inconnu de TASKFLOW, ou plusieurs portent ce nom.
 */
class NomInconnu extends RuntimeException
{
    /**
     * @param  list<string>  $proposes
     */
    public function __construct(string $message, public readonly array $proposes = [])
    {
        parent::__construct($message);
    }
}

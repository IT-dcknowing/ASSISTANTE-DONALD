<?php

namespace Donalde\Suite;

use RuntimeException;

/** Refus expliqué à Donalde : la phrase peut être dite au propriétaire. */
class Refus extends RuntimeException
{
    public function __construct(string $message, public readonly int $statut = 422)
    {
        parent::__construct($message);
    }
}

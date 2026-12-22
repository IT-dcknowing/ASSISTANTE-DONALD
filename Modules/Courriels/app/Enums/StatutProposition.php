<?php

namespace Modules\Courriels\Enums;

enum StatutProposition: string
{
    case Proposee = 'proposee';
    case Acceptee = 'acceptee';
    case Ecartee = 'ecartee';
}

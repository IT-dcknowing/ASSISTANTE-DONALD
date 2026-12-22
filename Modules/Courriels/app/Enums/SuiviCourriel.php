<?php

namespace Modules\Courriels\Enums;

enum SuiviCourriel: string
{
    case Aucun = 'aucun';
    case ATraiter = 'a_traiter';
    case Repondu = 'repondu';
    case Traite = 'traite';

    public function libelle(): string
    {
        return match ($this) {
            self::Aucun => 'Pour information',
            self::ATraiter => 'À traiter',
            self::Repondu => 'Répondu',
            self::Traite => 'Traité',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Aucun => '',
            self::ATraiter => 'b-attention',
            self::Repondu, self::Traite => 'b-ok',
        };
    }
}

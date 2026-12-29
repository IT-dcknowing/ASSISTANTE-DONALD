<?php

namespace Modules\Travaux\Enums;

enum TypeRecherche: string
{
    case Fiscal = 'fiscal';
    case Concurrence = 'concurrence';
    case Libre = 'libre';

    public function libelle(): string
    {
        return match ($this) {
            self::Fiscal => 'Veille fiscale',
            self::Concurrence => 'Veille concurrentielle',
            self::Libre => 'Recherche',
        };
    }
}

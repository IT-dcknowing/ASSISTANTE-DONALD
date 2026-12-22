<?php

namespace Modules\Courriels\Enums;

enum UrgenceCourriel: string
{
    case Haute = 'haute';
    case Normale = 'normale';
    case Basse = 'basse';

    public function libelle(): string
    {
        return match ($this) {
            self::Haute => 'Urgent',
            self::Normale => 'Normal',
            self::Basse => 'Peu pressé',
        };
    }

    public function feu(): string
    {
        return match ($this) {
            self::Haute => 'feu-rouge',
            self::Normale => 'feu-orange',
            self::Basse => 'feu-vert',
        };
    }
}

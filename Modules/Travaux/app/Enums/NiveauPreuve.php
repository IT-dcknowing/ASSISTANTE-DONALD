<?php

namespace Modules\Travaux\Enums;

/**
 * Ce que l'application a pu contrôler elle-même d'un élément trouvé sur internet.
 */
enum NiveauPreuve: string
{
    case Officiel = 'officiel';
    case Lu = 'lu';
    case Rapporte = 'rapporte';
    case AVerifier = 'a_verifier';

    public function libelle(): string
    {
        return match ($this) {
            self::Officiel => 'Texte officiel lu',
            self::Lu => 'Source lue',
            self::Rapporte => 'Rapporté par un tiers, texte officiel non lu',
            self::AVerifier => 'Non vérifié à la source',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Officiel, self::Lu => 'b-ok',
            self::Rapporte => 'b-attention',
            self::AVerifier => 'b-alerte',
        };
    }
}

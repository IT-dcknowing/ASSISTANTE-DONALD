<?php

namespace Modules\Travaux\Enums;

enum StatutRecherche: string
{
    case EnAttente = 'en_attente';
    case EnCours = 'en_cours';
    case Terminee = 'terminee';
    case Echec = 'echec';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'Va démarrer',
            self::EnCours => 'En cours',
            self::Terminee => 'Terminée',
            self::Echec => 'Non aboutie',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::EnAttente, self::EnCours => 'b-or',
            self::Terminee => 'b-ok',
            self::Echec => 'b-alerte',
        };
    }
}

<?php

namespace Modules\Core\Enums;

/**
 * Les neuf domaines (pôles) de vie suivis par Donalde.
 *
 * Cahier des charges §2 et §8 : les six pôles initiaux fusionnés avec
 * les domaines du plan de match.
 */
enum Pole: string
{
    case Cabinet = 'cabinet';
    case Famille = 'famille';
    case Eglise = 'eglise';
    case Etudes = 'etudes';
    case Social = 'social';
    case Spirituel = 'spirituel';
    case Couple = 'couple';
    case Sante = 'sante';
    case Finances = 'finances';

    public function libelle(): string
    {
        return match ($this) {
            self::Cabinet => 'Cabinet DC-KNOWING',
            self::Famille => 'Famille',
            self::Eglise => 'Église',
            self::Etudes => 'Études',
            self::Social => 'Vie sociale',
            self::Spirituel => 'Spirituel',
            self::Couple => 'Couple',
            self::Sante => 'Santé',
            self::Finances => 'Finances perso',
        };
    }

    public function court(): string
    {
        return match ($this) {
            self::Cabinet => 'Cabinet',
            self::Finances => 'Finances',
            default => $this->libelle(),
        };
    }

    /**
     * Classe CSS de la pastille (voir resources/css/app.css).
     */
    public function pastille(): string
    {
        return 'pole-'.$this->value;
    }

    /**
     * Pôles qui relèvent du cabinet (données professionnelles).
     *
     * @return list<self>
     */
    public static function professionnels(): array
    {
        return [self::Cabinet];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $pole) {
            $options[$pole->value] = $pole->libelle();
        }

        return $options;
    }
}

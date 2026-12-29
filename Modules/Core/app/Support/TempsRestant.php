<?php

namespace Modules\Core\Support;

use Illuminate\Support\Carbon;

/**
 * Temps qui reste avant une échéance, dit comme on le dirait : « 3 heures »,
 * « Demain », « 5 jours », « En retard de 2 jours ».
 */
final class TempsRestant
{
    public const RETARD = 'retard';

    public const JOUR = 'jour';

    public const CINQ_JOURS = 'cinq';

    public const DIX_JOURS = 'dix';

    public const PLUS_TARD = 'loin';

    /**
     * @param  bool  $aUneHeure  Faux quand seul le jour compte
     */
    public function __construct(public readonly Carbon $echeance, public readonly bool $aUneHeure = false) {}

    public function jours(): int
    {
        return (int) today()->diffInDays($this->echeance->copy()->startOfDay(), false);
    }

    public function estDepasse(): bool
    {
        return $this->aUneHeure ? $this->echeance->isPast() : $this->jours() < 0;
    }

    public function enClair(): string
    {
        $jours = $this->jours();
        if ($this->estDepasse()) {
            return $jours < 0 ? 'En retard de '.self::pluriel(-$jours, 'jour') : 'En retard de '.$this->heures();
        }

        return match (true) {
            $jours === 0 => $this->aUneHeure ? 'Dans '.$this->heures() : 'Aujourd’hui',
            $jours === 1 => 'Demain'.($this->aUneHeure ? ' '.$this->echeance->format('H\hi') : ''),
            default => 'Dans '.self::pluriel($jours, 'jour'),
        };
    }

    /**
     * @return self::RETARD|self::JOUR|self::CINQ_JOURS|self::DIX_JOURS|self::PLUS_TARD
     */
    public function tranche(): string
    {
        $jours = $this->jours();

        return match (true) {
            $this->estDepasse() => self::RETARD,
            $jours === 0 => self::JOUR,
            $jours <= 5 => self::CINQ_JOURS,
            $jours <= 10 => self::DIX_JOURS,
            default => self::PLUS_TARD,
        };
    }

    public function badge(): string
    {
        return match (true) {
            $this->estDepasse() => 'b-alerte',
            $this->jours() <= 1 => 'b-attention',
            $this->jours() <= 5 => 'b-or',
            default => 'b-contour',
        };
    }

    private function heures(): string
    {
        $minutes = max(1, (int) round(abs(now()->diffInMinutes($this->echeance))));

        return $minutes < 60 ? self::pluriel($minutes, 'minute') : self::pluriel((int) round($minutes / 60), 'heure');
    }

    private static function pluriel(int $nombre, string $mot): string
    {
        return $nombre.' '.$mot.($nombre > 1 ? 's' : '');
    }
}

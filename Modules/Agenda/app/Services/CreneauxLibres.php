<?php

namespace Modules\Agenda\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Modules\Agenda\Models\Evenement;

/**
 * Trous de l'agenda. Les créneaux que le plan du jour réserve de lui-même ne
 * comptent pas : ils se déplacent quand un rendez-vous arrive. Une journée
 * entière (anniversaire, échéance) n'occupe pas les heures.
 */
class CreneauxLibres
{
    public const DEBUT = '08:00';

    public const FIN = '18:00';

    private const JOURS_MAX = 60;

    /**
     * Plages libres d'au moins la durée voulue, dans l'ordre.
     *
     * @param  list<int>  $sauf  Événements à ignorer (ceux que l'on déplace)
     * @return Collection<int, array{debut: Carbon, fin: Carbon}>
     */
    public function plages(Carbon $du, Carbon $au, int $minutes, string $de = self::DEBUT, string $a = self::FIN, bool $dimanche = false, array $sauf = []): Collection
    {
        [$de, $a] = [self::heure($de), self::heure($a)];
        $minimum = now()->addMinutes(5)->ceilMinutes(15);
        $jour = $du->copy()->startOfDay()->max(today());
        $dernier = $au->copy()->startOfDay()->min($jour->copy()->addDays(self::JOURS_MAX));

        $occupe = Evenement::query()->rendezVous()->where('toute_journee', false)->whereKeyNot($sauf)
            ->entre($jour->copy(), $dernier->copy()->endOfDay())->get()
            ->map(fn (Evenement $e): array => ['debut' => $e->debut_at, 'fin' => $e->finEffective()])
            ->toBase();

        $plages = collect();
        for (; $jour->lte($dernier); $jour->addDay()) {
            if ($jour->isSunday() && ! $dimanche) {
                continue;
            }
            $curseur = $jour->copy()->setTimeFromTimeString($de)->max($minimum);
            $limite = $jour->copy()->setTimeFromTimeString($a);

            foreach ($occupe as $prise) {
                if ($prise['fin']->lte($curseur) || $prise['debut']->gte($limite)) {
                    continue;
                }
                $this->garder($plages, $curseur, $prise['debut'], $minutes);
                $curseur = $curseur->max($prise['fin'])->copy();
            }
            $this->garder($plages, $curseur, $limite, $minutes);
        }

        return $plages;
    }

    /**
     * « 8h », « 08h30 » et « 8:30 » deviennent « 08:30 ».
     */
    private static function heure(string $saisie): string
    {
        if (preg_match('/^\s*(\d{1,2})\s*(?:[h:]\s*(\d{2})?)?\s*$/i', $saisie, $m) !== 1 || (int) $m[1] > 23 || (int) ($m[2] ?? 0) > 59) {
            throw new InvalidArgumentException("Heure incomprise : « {$saisie} ». Utilise le format HH:MM.");
        }

        return sprintf('%02d:%02d', $m[1], $m[2] ?? 0);
    }

    /**
     * Rendez-vous qui chevauchent la plage donnée.
     *
     * @return Collection<int, string>
     */
    public static function chevauchements(Carbon $debut, Carbon $fin, ?int $sauf = null): Collection
    {
        return Evenement::query()->rendezVous()->where('toute_journee', false)
            ->when($sauf, fn ($q) => $q->whereKeyNot($sauf))
            ->entre($debut, $fin)->get()
            ->filter(fn (Evenement $e): bool => $e->debut_at->lt($fin) && $e->finEffective()->gt($debut))
            ->map(fn (Evenement $e): string => $e->titre.' ('.$e->debut_at->format('H\hi').'–'.$e->finEffective()->format('H\hi').')')
            ->toBase()->values();
    }

    /**
     * @param  Collection<int, array{debut: Carbon, fin: Carbon}>  $plages
     */
    private function garder(Collection $plages, Carbon $debut, Carbon $fin, int $minutes): void
    {
        if ($debut->copy()->addMinutes($minutes)->lte($fin)) {
            $plages->push(['debut' => $debut->copy(), 'fin' => $fin->copy()]);
        }
    }
}

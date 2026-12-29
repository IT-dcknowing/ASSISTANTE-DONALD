<?php

namespace Modules\Taches\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Models\Setting;
use Modules\Taches\Models\Tache;

/**
 * Plan de la journée que Donalde tient toute seule : elle réserve dans l'agenda
 * un créneau aux tâches les plus importantes, prévient quand il commence et se
 * réorganise quand un rendez-vous arrive ou qu'une tâche est faite.
 *
 * Elle ne touche qu'à ses propres créneaux. Un créneau que le propriétaire a
 * supprimé, ici ou dans Google, n'est pas reproposé dans la journée.
 */
class PlanDuJour
{
    /** Tâches déjà placées aujourd'hui, même si leur créneau a disparu depuis. */
    private const REGLAGE = 'plan.jour';

    /**
     * Créneaux dont la tâche est encore à faire, dans l'ordre de la journée.
     *
     * @return Collection<int, array{tache: Tache, debut: Carbon, fin: Carbon}>
     */
    public function creneaux(): Collection
    {
        $reserves = $this->reserves();
        $taches = Tache::query()->duJour()->whereKey($reserves->pluck('tache_id'))->get()->keyBy('id');

        return $reserves->filter(fn (Evenement $e): bool => $taches->has($e->tache_id))
            ->map(fn (Evenement $e): array => ['tache' => $taches[$e->tache_id], 'debut' => $e->debut_at, 'fin' => $e->finEffective()])
            ->toBase()->values();
    }

    /**
     * Garde les créneaux encore valables, libère les autres et complète.
     */
    public function ajuster(): void
    {
        $maximum = min(8, max(0, (int) Setting::lire('plan.taches_max', 3)));
        $candidates = Tache::query()->duJour()->parPriorite()->limit(50)->get()->keyBy('id');
        $occupe = $this->rendezVous();
        $placees = $avant = $this->placees();

        $gardes = $this->reserves()->filter(function (Evenement $reserve) use ($maximum, $candidates, $occupe, &$placees): bool {
            // Un créneau commencé ou passé reste compté : Donalde ne remplit pas la journée sans fin.
            if ($reserve->debut_at->lte(now())) {
                return true;
            }
            if ($maximum > 0 && $candidates->has($reserve->tache_id) && $this->estLibre($reserve->debut_at, $reserve->finEffective(), $occupe)) {
                return true;
            }
            $reserve->delete();
            $placees = array_values(array_diff($placees, [$reserve->tache_id]));

            return false;
        })->toBase();

        $occupe = $occupe->concat($gardes->map(fn (Evenement $e): array => ['debut' => $e->debut_at, 'fin' => $e->finEffective()]));
        $nombre = $gardes->count();

        if (! now()->isSunday()) {
            foreach ($candidates->except([...$placees, ...$this->planifieesSurDemande()]) as $tache) {
                if ($nombre >= $maximum) {
                    break;
                }
                $creneau = $this->chercher($tache, $occupe);
                if ($creneau === null) {
                    continue;
                }
                $this->reserver($tache, $creneau);
                $occupe->push($creneau);
                $placees[] = $tache->id;
                $nombre++;
            }
        }

        if ($placees !== $avant) {
            Setting::ecrire(self::REGLAGE, ['jour' => today()->toDateString(), 'taches' => $placees]);
        }
    }

    /**
     * @param  array{debut: Carbon, fin: Carbon}  $creneau
     */
    private function reserver(Tache $tache, array $creneau): void
    {
        Evenement::query()->create([
            'titre' => $tache->titre,
            'pole' => $tache->pole,
            'debut_at' => $creneau['debut'],
            'fin_at' => $creneau['fin'],
            'source' => Evenement::SOURCE_PLAN,
            'tache_id' => $tache->id,
        ]);
    }

    /**
     * Premier trou assez long, avant l'heure limite de la tâche si elle en a une.
     *
     * @param  Collection<int, array{debut: Carbon, fin: Carbon}>  $occupe
     * @return array{debut: Carbon, fin: Carbon}|null
     */
    private function chercher(Tache $tache, Collection $occupe): ?array
    {
        $limite = today()->setTimeFromTimeString((string) config('taches.plan.fin', '18:00'));
        if ($tache->aUneHeure() && $tache->echeance_at->isToday() && $tache->echeance_at->isFuture()) {
            $limite = $limite->min($tache->echeance_at);
        }

        $debut = today()->setTimeFromTimeString((string) config('taches.plan.debut', '08:00'))->max(now()->addMinutes(10)->ceilMinutes(15));
        $duree = (int) config('taches.plan.duree_minutes', 45);

        while (($fin = $debut->copy()->addMinutes($duree))->lte($limite)) {
            if ($this->estLibre($debut, $fin, $occupe)) {
                return ['debut' => $debut, 'fin' => $fin];
            }
            $debut = $debut->copy()->addMinutes(15);
        }

        return null;
    }

    /**
     * @param  Collection<int, array{debut: Carbon, fin: Carbon}>  $occupe
     */
    private function estLibre(Carbon $debut, Carbon $fin, Collection $occupe): bool
    {
        return ! $occupe->contains(fn (array $o): bool => $debut->lt($o['fin']) && $fin->gt($o['debut']));
    }

    /**
     * @return Collection<int, array{debut: Carbon, fin: Carbon}>
     */
    private function rendezVous(): Collection
    {
        return Evenement::query()->rendezVous()->where('toute_journee', false)->entre(today(), today()->endOfDay())->get()
            ->map(fn (Evenement $e): array => ['debut' => $e->debut_at, 'fin' => $e->finEffective()])->toBase();
    }

    /**
     * @return Collection<int, Evenement>
     */
    private function reserves(): Collection
    {
        return Evenement::query()->where('source', Evenement::SOURCE_PLAN)->whereNotNull('tache_id')
            ->whereBetween('debut_at', [today(), today()->endOfDay()])->orderBy('debut_at')->get();
    }

    /**
     * Tâches que la personne a fait placer aujourd'hui ou plus tard : ne pas les placer une seconde fois.
     *
     * @return list<int>
     */
    private function planifieesSurDemande(): array
    {
        return Evenement::query()->rendezVous()->whereNotNull('tache_id')->where('debut_at', '>=', today())->pluck('tache_id')->unique()->values()->all();
    }

    /**
     * @return list<int>
     */
    private function placees(): array
    {
        $plan = Setting::lire(self::REGLAGE);

        return is_array($plan) && ($plan['jour'] ?? null) === today()->toDateString() ? array_values((array) ($plan['taches'] ?? [])) : [];
    }
}

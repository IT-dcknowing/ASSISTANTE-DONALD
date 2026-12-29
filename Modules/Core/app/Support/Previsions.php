<?php

namespace Modules\Core\Support;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Registre de ce qui est planifié : chaque module y déclare ses dates à venir,
 * Core les réunit dans l'ordre du calendrier (volet de la discussion).
 */
class Previsions
{
    /** @var array<string, array{domaine: string, icone: string, fabrique: Closure}> */
    private array $sources = [];

    /**
     * @param  Closure(Carbon, Carbon): iterable<Prevu>  $fabrique  reçoit le début et la fin de la période ; lecture seule, sans appel réseau
     */
    public function ajouter(string $cle, string $domaine, string $icone, Closure $fabrique): void
    {
        $this->sources[$cle] = compact('domaine', 'icone', 'fabrique');
    }

    /**
     * Une source en panne n'empêche pas de lire les autres.
     *
     * @return Collection<int, Prevu>
     */
    public function entre(Carbon $debut, Carbon $fin): Collection
    {
        $prevus = [];
        foreach ($this->sources as $source) {
            try {
                foreach (($source['fabrique'])($debut->copy(), $fin->copy()) as $prevu) {
                    $prevu->domaine = $source['domaine'];
                    $prevu->icone = $source['icone'];
                    $prevus[] = $prevu;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return collect($prevus)->sortBy([
            fn (Prevu $a, Prevu $b): int => $a->quand->toDateString() <=> $b->quand->toDateString(),
            fn (Prevu $a, Prevu $b): int => $b->touteLaJournee <=> $a->touteLaJournee,
            fn (Prevu $a, Prevu $b): int => $a->quand <=> $b->quand,
        ])->values();
    }
}

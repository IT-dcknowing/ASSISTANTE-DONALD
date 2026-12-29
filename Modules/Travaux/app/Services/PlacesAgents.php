<?php

namespace Modules\Travaux\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Jobs\ExecuterTravail;
use Modules\Travaux\Models\Travail;

/**
 * Places des agents : plusieurs travaux avancent en même temps, dans la limite
 * réglée par l'administrateur. Les suivants attendent, puis partent tout seuls,
 * dans l'ordre, dès qu'un agent a fini.
 */
class PlacesAgents
{
    public function __construct(private ReglagesAgent $reglages) {}

    public function occupees(): int
    {
        return Travail::query()->where('statut', StatutTravail::EnCours)->count();
    }

    public function total(): int
    {
        return $this->reglages->simultanes();
    }

    /**
     * Prend une place pour ce travail. Faux si toutes sont occupées : il garde son tour.
     */
    public function prendre(Travail $travail): bool
    {
        if ($travail->statut === StatutTravail::EnCours) {
            return true;
        }

        return Cache::lock('travaux-places', 10)->block(5, function () use ($travail): bool {
            $travail->refresh();
            if ($travail->statut !== StatutTravail::EnAttente) {
                return $travail->statut === StatutTravail::EnCours;
            }
            if ($this->occupees() >= $this->total()) {
                return false;
            }

            return $travail->update(['statut' => StatutTravail::EnCours, 'activite_at' => now()]);
        });
    }

    /**
     * Fait partir les travaux qui attendent, autant qu'il reste de places.
     */
    public function appelerLesSuivants(): void
    {
        $libres = $this->total() - $this->occupees();
        if ($libres <= 0) {
            return;
        }

        Travail::query()->where('statut', StatutTravail::EnAttente)->oldest('id')->limit($libres)->pluck('id')
            ->each(fn (int $id) => ExecuterTravail::dispatch($id));
    }
}

<?php

namespace Modules\Travaux\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Travaux\Models\Recherche;
use Modules\Travaux\Services\VeilleWeb;

/**
 * Recherche faite en arrière-plan. Elle peut durer plus que le délai de reprise
 * de la file : un second passage trouve la recherche déjà prise et ne fait rien.
 */
class MenerRecherche implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 900;

    public function __construct(public int $rechercheId) {}

    public function handle(VeilleWeb $veille): void
    {
        $recherche = Recherche::query()->find($this->rechercheId);
        if ($recherche !== null) {
            $veille->mener($recherche);
        }
    }
}

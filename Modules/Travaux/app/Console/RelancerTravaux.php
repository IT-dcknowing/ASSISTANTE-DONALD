<?php

namespace Modules\Travaux\Console;

use Illuminate\Console\Command;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Jobs\ExecuterTravail;
use Modules\Travaux\Models\Travail;

/**
 * Filet de sécurité : relance le suivi des travaux restés sans passage
 * (redémarrage du serveur, file d'attente vidée).
 */
class RelancerTravaux extends Command
{
    protected $signature = 'donald:travaux:relancer';

    protected $description = 'Relance le suivi des travaux longs de Donalde restés sans activité';

    public function handle(): int
    {
        $limite = now()->subMinutes(3);

        $travaux = Travail::query()
            ->whereIn('statut', [StatutTravail::EnAttente, StatutTravail::EnCours])
            ->where(fn ($q) => $q->where('activite_at', '<', $limite)->orWhere(fn ($r) => $r->whereNull('activite_at')->where('created_at', '<', $limite)))
            ->pluck('id');

        foreach ($travaux as $id) {
            ExecuterTravail::dispatch($id);
        }

        $this->info($travaux->count().' travail(s) relancé(s).');

        return self::SUCCESS;
    }
}

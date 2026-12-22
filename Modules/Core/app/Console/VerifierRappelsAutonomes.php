<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Models\EtatPoint;
use Modules\Core\Services\Suivi;

/**
 * Veille autonome de Donald sur tous les modules. À chaque passage : alertes
 * immédiates (rendez-vous dans 30 min, urgence). Avec --rappels, aux heures
 * réglées : un rappel groupé de ce qui traîne. Jamais deux fois la même chose.
 */
class VerifierRappelsAutonomes extends Command
{
    protected $signature = 'donald:notifications:verifier
        {--rappels : Envoie aussi le rappel groupé des points laissés sans suite}';

    protected $description = 'Émet les alertes et rappels autonomes de Donald (tous modules)';

    public function handle(Suivi $suivi): int
    {
        $this->info($suivi->signaler().' alerte(s) émise(s).');

        if ($this->option('rappels')) {
            $this->info($suivi->rappeler().' point(s) rappelé(s).');
            EtatPoint::query()->where('updated_at', '<', now()->subYear())->delete();
        }

        return self::SUCCESS;
    }
}

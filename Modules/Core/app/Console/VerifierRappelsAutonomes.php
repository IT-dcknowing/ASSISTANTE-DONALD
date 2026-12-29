<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Models\EtatPoint;
use Modules\Core\Services\AnalyseProactive;
use Modules\Core\Services\Suivi;

/**
 * Veille autonome de Donalde sur tous les modules. À chaque passage : alertes
 * immédiates (rendez-vous dans 30 min, urgence) et analyse proactive de la mémoire.
 * Avec --rappels, aux heures réglées : un rappel groupé de ce qui traîne.
 */
class VerifierRappelsAutonomes extends Command
{
    protected $signature = 'donald:notifications:verifier
        {--rappels : Envoie aussi le rappel groupé des points laissés sans suite}';

    protected $description = 'Émet les alertes et rappels autonomes de Donalde (tous modules)';

    public function handle(Suivi $suivi, AnalyseProactive $analyse): int
    {
        $this->info($suivi->signaler().' alerte(s) émise(s).');
        $this->info($analyse->analyserMemoire().' analyse(s) proactive(s) mémoire émise(s).');

        if ($this->option('rappels')) {
            $this->info($suivi->rappeler().' point(s) rappelé(s).');
            EtatPoint::query()->where('updated_at', '<', now()->subYear())->delete();
        }

        return self::SUCCESS;
    }
}

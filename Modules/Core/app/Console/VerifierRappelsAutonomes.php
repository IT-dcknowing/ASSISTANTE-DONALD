<?php

namespace Modules\Core\Console;

use Closure;
use Illuminate\Console\Command;
use Modules\Core\Models\EtatPoint;
use Modules\Core\Services\Alertes;
use Modules\Core\Services\AnalyseProactive;
use Modules\Core\Services\Suivi;
use Throwable;

/**
 * Veille autonome de Donalde sur tous les modules. À chaque passage : alertes
 * immédiates (rendez-vous dans 30 min, urgence) et analyse proactive de la mémoire.
 * Avec --rappels, aux heures réglées : un rappel groupé de ce qui traîne.
 */
class VerifierRappelsAutonomes extends Command
{
    protected $signature = 'donald:notifications:verifier
        {--rappels : Envoie aussi le rappel groupé des points laissés sans suite}
        {--source= : Ne vérifie que les alertes immédiates de cette source (« agenda »), sans appel à Claude}';

    protected $description = 'Émet les alertes et rappels autonomes de Donalde (tous modules)';

    public function handle(Suivi $suivi, AnalyseProactive $analyse, Alertes $alertes): int
    {
        if (filled($source = $this->option('source'))) {
            $this->etape(fn () => $this->info($suivi->signaler((string) $source).' alerte(s) émise(s).'));

            return self::SUCCESS;
        }

        $alertes->noterPassage();

        $this->etape(fn () => $this->info($suivi->signaler().' alerte(s) émise(s).'));
        if ($this->option('rappels')) {
            $this->etape(fn () => $this->info($suivi->rappeler().' point(s) rappelé(s).'));
            EtatPoint::query()->where('updated_at', '<', now()->subYear())->delete();
        }
        // En dernier : elle appelle Claude, donc la plus lente et la plus exposée aux pannes.
        $this->etape(fn () => $this->info($analyse->analyserMemoire().' analyse(s) proactive(s) mémoire émise(s).'));

        return self::SUCCESS;
    }

    /**
     * Une étape en panne est signalée dans les journaux sans priver des autres.
     */
    private function etape(Closure $etape): void
    {
        try {
            $etape();
        } catch (Throwable $exception) {
            report($exception);
            $this->warn('Étape ignorée après une erreur (voir les journaux).');
        }
    }
}

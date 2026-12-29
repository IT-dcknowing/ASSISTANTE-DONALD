<?php

namespace Modules\Travaux\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Services\ConduiteTravail;
use Throwable;

/**
 * Fait avancer un travail par passages courts (sous le délai de reprise de la
 * file d'attente), puis se relance : un travail de plusieurs heures ne bloque
 * jamais un processus, et reprend là où il s'était arrêté (curseur enregistré)
 * après un redémarrage du serveur.
 */
class ExecuterTravail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $travailId) {}

    public function handle(ConduiteTravail $conduite): void
    {
        $travail = Travail::query()->find($this->travailId);
        if ($travail === null || $travail->statut->estFini()) {
            return;
        }

        // Un seul passage à la fois par travail (relances planifiées comprises).
        $verrou = Cache::lock('travail-'.$travail->id, 120);
        if (! $verrou->get()) {
            return;
        }

        $intervalle = max(0, (int) config('travaux.suivi.intervalle', 5));
        $finDuPassage = microtime(true) + max(5, (int) config('travaux.suivi.passage_secondes', 50));

        try {
            if (! $conduite->moteurDisponible()) {
                $travail->noterEtape('erreur', 'Moteur indisponible (clé Claude absente ou agent désactivé par l’administrateur).');
                $conduite->finir($travail, StatutTravail::Echec, 'Le moteur de Donalde n’est pas disponible : clé API Claude absente ou agent désactivé dans la console d’administration.');

                return;
            }

            $conduite->demarrer($travail);

            do {
                if ($conduite->suivre($travail)) {
                    return;
                }
                if ($intervalle > 0) {
                    sleep($intervalle);
                }
            } while (microtime(true) < $finDuPassage);
        } catch (Throwable $exception) {
            if ($this->incident($travail->fresh() ?? $travail, $exception, $conduite)) {
                return;
            }
        } finally {
            $verrou->release();
        }

        self::dispatch($this->travailId)->delay(now()->addSeconds($intervalle));
    }

    /**
     * Incident de communication : nouvel essai au prochain passage, abandon
     * après plusieurs échecs consécutifs. Renvoie vrai si le travail est clos.
     */
    private function incident(Travail $travail, Throwable $exception, ConduiteTravail $conduite): bool
    {
        Log::warning('Travaux : incident', ['travail' => $travail->id, 'message' => $exception->getMessage()]);

        if ($travail->statut->estFini()) {
            return true;
        }

        $travail->incidents++;
        $travail->noterEtape('info', 'Incident de communication avec le service, nouvel essai…');
        $travail->save();

        if ($travail->incidents >= max(1, (int) config('travaux.suivi.incidents_max', 10))) {
            $conduite->finir($travail, StatutTravail::Echec, 'Le service n’a pas répondu après plusieurs essais. Réessayez plus tard.');

            return true;
        }

        return false;
    }
}

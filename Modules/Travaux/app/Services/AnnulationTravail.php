<?php

namespace Modules\Travaux\Services;

use Modules\Core\Models\AuditLog;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\Travail;
use Throwable;

/**
 * Arrêt d'un travail de fond, demandé à l'écran ou dans la discussion.
 */
class AnnulationTravail
{
    public function __construct(private MoteurAgent $moteur, private PlacesAgents $places) {}

    /**
     * @return bool Faux si le travail était déjà fini
     */
    public function annuler(Travail $travail, string $acteur = 'utilisateur'): bool
    {
        if ($travail->statut->estFini()) {
            return false;
        }

        if ($travail->session_id !== null) {
            try {
                $this->moteur->interrompre($travail->session_id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $travail->noterEtape('erreur', 'Travail annulé par l’utilisateur.');
        $travail->fill(['statut' => StatutTravail::Annule, 'fin_at' => now()])->save();
        AuditLog::noter('travail.annule', $travail, acteur: $acteur);
        $this->places->appelerLesSuivants();

        return true;
    }
}

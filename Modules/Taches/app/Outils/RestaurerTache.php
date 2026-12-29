<?php

namespace Modules\Taches\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Models\Tache;

/**
 * Rattrape une suppression : les tâches supprimées restent récupérables.
 */
class RestaurerTache implements OutilDonalde
{
    public function __construct(private MiroirTaches $miroir) {}

    public function nom(): string
    {
        return 'restaurer_tache';
    }

    public function description(): string
    {
        return 'Récupère une tâche supprimée (« remets la tâche que tu viens de supprimer »). Sans identifiant, liste les dernières tâches supprimées.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer']],
        ];
    }

    public function executer(array $parametres): array
    {
        if (! isset($parametres['id'])) {
            $supprimees = Tache::onlyTrashed()->latest('deleted_at')->limit(15)->get();

            return [
                'ok' => true,
                'resume' => $supprimees->isEmpty() ? 'Aucune tâche supprimée à récupérer.' : $supprimees->count().' tâche(s) supprimée(s) récupérable(s).',
                'taches' => $supprimees->map(fn (Tache $t): array => ['id' => $t->id, 'titre' => $t->titre, 'supprimee_le' => $t->deleted_at?->format('d/m/Y H:i')])->all(),
            ];
        }

        $tache = Tache::onlyTrashed()->find((int) $parametres['id']);
        if ($tache === null) {
            return ['ok' => false, 'erreur' => 'Cette tâche n’est pas parmi les tâches supprimées.'];
        }

        $tache->restore();
        AuditLog::noter('tache.restauree', $tache, ['titre' => $tache->titre], 'donalde');

        $etat = $this->miroir->envoyer($tache);

        return ['ok' => true, 'id' => $tache->id, 'resume' => "Tâche « {$tache->titre} » récupérée.".($etat !== null ? ' '.$etat : ''), 'lien' => route('taches.edit', $tache)];
    }
}

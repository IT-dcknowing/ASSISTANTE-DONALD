<?php

namespace Modules\Tiers\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Tiers\Models\Mission;

class TraiterEcheanceMission implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'traiter_echeance_mission';
    }

    public function description(): string
    {
        return 'Marque comme faite l’échéance en cours d’une mission (« la TVA de SOTRA est déposée ») et passe à la suivante selon la périodicité ; une mission ponctuelle se termine. Identifiant obtenu via echeances_missions ou rechercher_tiers. À n’appeler qu’une fois par échéance.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'echeance' => ['type' => 'string', 'description' => 'Date de l’échéance traitée, AAAA-MM-JJ, telle que renvoyée par la liste'],
            ],
            'required' => ['id', 'echeance'],
        ];
    }

    public function executer(array $parametres): array
    {
        if ($this->contexte->messageUtilisateurId() === null) {
            return ['ok' => false, 'erreur' => 'Une échéance ne se traite que sur demande, dans la discussion.'];
        }

        $mission = Mission::query()->with('tiers:id,raison_sociale,sigle')->find((int) ($parametres['id'] ?? 0));
        if ($mission === null) {
            return ['ok' => false, 'erreur' => 'Mission introuvable.'];
        }
        // La date évite de sauter une période si l'outil est appelé deux fois.
        if ($mission->prochaine_echeance?->toDateString() !== ($parametres['echeance'] ?? null)) {
            return ['ok' => false, 'erreur' => 'L’échéance en cours de cette mission est '.($mission->prochaine_echeance?->toDateString() ?? 'vide').' : rien n’a été changé.'];
        }

        $libelle = $mission->echeance_libelle ?: 'Échéance';
        $mission->traiterEcheance();
        AuditLog::noter('mission.echeance_traitee', $mission, acteur: 'donalde');

        return [
            'ok' => true,
            'resume' => "{$libelle} de {$mission->tiers->nomAffiche()} : fait.".($mission->prochaine_echeance ? ' Prochaine échéance le '.$mission->prochaine_echeance->format('d/m/Y').'.' : ''),
        ];
    }
}

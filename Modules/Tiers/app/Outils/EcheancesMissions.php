<?php

namespace Modules\Tiers\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Tiers\Enums\TypeMission;
use Modules\Tiers\Models\Mission;

/**
 * Échéances des missions clients (déclarations, clôtures, rapports d'audit…).
 */
class EcheancesMissions implements OutilDonalde
{
    public function nom(): string
    {
        return 'echeances_missions';
    }

    public function description(): string
    {
        return 'Liste les échéances à venir ou en retard des missions clients du cabinet (comptabilité, fiscalité, audit, paie…). À utiliser pour « qu’est-ce qui tombe cette semaine ? », « quels clients en retard en fiscalité ? ».';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'jours' => ['type' => 'integer', 'description' => 'Horizon en jours à partir d’aujourd’hui (retards inclus). Défaut 7.', 'minimum' => 0, 'maximum' => 365],
                'type' => ['type' => 'string', 'enum' => array_keys(TypeMission::options()), 'description' => 'Limiter à un métier'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $jours = max(0, min(365, (int) ($parametres['jours'] ?? 7)));
        $type = TypeMission::tryFrom((string) ($parametres['type'] ?? ''));

        $missions = Mission::query()
            ->with(['tiers:id,raison_sociale,sigle', 'responsable:id,name'])
            ->echeantAvant(today()->addDays($jours))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderBy('prochaine_echeance')
            ->limit(30)
            ->get();

        return [
            'ok' => true,
            'resume' => $missions->isEmpty()
                ? "Aucune échéance de mission dans les {$jours} prochains jours."
                : $missions->count().' échéance(s), dont '.$missions->filter->enRetard()->count().' en retard.',
            'echeances' => $missions->map(fn (Mission $m): array => [
                'id' => $m->id,
                'client' => $m->tiers->nomAffiche(),
                'metier' => $m->type->libelle(),
                'mission' => $m->titre(),
                'objet' => $m->echeance_libelle,
                'date' => $m->prochaine_echeance?->toDateString(),
                'en_retard' => $m->enRetard(),
                'responsable' => $m->responsable?->name,
            ])->all(),
        ];
    }
}

<?php

namespace Modules\Tiers\Outils;

use App\Models\User;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Tiers\Enums\Periodicite;
use Modules\Tiers\Enums\StatutMission;
use Modules\Tiers\Enums\TypeMission;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Models\Tiers;

class EnregistrerMission implements OutilDonalde
{
    public function nom(): string
    {
        return 'enregistrer_mission';
    }

    public function description(): string
    {
        return "Crée directement une mission du cabinet pour un client (tiers_id obtenu via rechercher_tiers), ou la modifie si 'id' est fourni : métier, intitulé, statut, exercice, périodicité, honoraires (FCFA), prochaine échéance et son objet, dates, responsable. Seuls les champs fournis changent.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'Absent pour une création'],
                'tiers_id' => ['type' => 'integer', 'description' => 'Obligatoire pour une création'],
                'type' => ['type' => 'string', 'enum' => array_keys(TypeMission::options())],
                'intitule' => ['type' => 'string'],
                'statut' => ['type' => 'string', 'enum' => array_keys(StatutMission::options())],
                'exercice' => ['type' => 'integer'],
                'periodicite' => ['type' => 'string', 'enum' => array_keys(Periodicite::options())],
                'honoraires' => ['type' => 'integer'],
                'prochaine_echeance' => ['type' => 'string', 'description' => 'Date AAAA-MM-JJ'],
                'echeance_libelle' => ['type' => 'string', 'description' => 'Objet de l’échéance (ex. déclaration TVA)'],
                'debut' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'fin' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'responsable' => ['type' => 'string', 'description' => 'Nom du collaborateur chargé de la mission'],
                'notes' => ['type' => 'string'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $mission = isset($parametres['id']) ? Mission::query()->find($parametres['id']) : new Mission;
        if (! $mission) {
            return ['ok' => false, 'erreur' => 'Mission introuvable.'];
        }
        if (! $mission->exists) {
            $tiers = Tiers::query()->find($parametres['tiers_id'] ?? 0);
            if (! $tiers) {
                return ['ok' => false, 'erreur' => 'Client introuvable : cherche-le d’abord avec rechercher_tiers.'];
            }
            $mission->tiers()->associate($tiers);
            $mission->type = TypeMission::tryFrom((string) ($parametres['type'] ?? '')) ?? TypeMission::Comptabilite;
        }

        $mission->fill(array_intersect_key($parametres, array_flip(['intitule', 'exercice', 'honoraires', 'prochaine_echeance', 'echeance_libelle', 'debut', 'fin', 'notes'])));
        foreach (['type' => TypeMission::class, 'statut' => StatutMission::class, 'periodicite' => Periodicite::class] as $champ => $enum) {
            if (isset($parametres[$champ]) && $valeur = $enum::tryFrom((string) $parametres[$champ])) {
                $mission->{$champ} = $valeur;
            }
        }

        if (filled($parametres['responsable'] ?? null)) {
            $responsables = User::query()->where('actif', true)->where('name', 'like', '%'.trim($parametres['responsable']).'%')->pluck('id');
            if ($responsables->count() !== 1) {
                return ['ok' => false, 'erreur' => $responsables->isEmpty() ? 'Aucun collaborateur actif à ce nom.' : 'Plusieurs collaborateurs portent ce nom : demande lequel.'];
            }
            $mission->responsable_id = $responsables->first();
        }

        $creation = ! $mission->exists;
        $mission->save();
        AuditLog::noter($creation ? 'mission.creee' : 'mission.modifiee', $mission, ['mission' => $mission->titre()], 'donalde');

        return [
            'ok' => true,
            'id' => $mission->id,
            'resume' => sprintf('Mission « %s » (%s) %s.', $mission->titre(), $mission->tiers->nomAffiche(), $creation ? 'créée' : 'mise à jour'),
        ];
    }
}

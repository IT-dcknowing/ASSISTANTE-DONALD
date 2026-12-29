<?php

namespace Modules\Tiers\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Tiers\Models\Mission;

/**
 * Échéances clients dépassées ou à moins de dix jours (cahier §15 : rappel à
 * J-3, rouge si rien n'est fait). Le briefing donne déjà la semaine.
 */
class MissionsASuivre implements SourceDePoints
{
    public function points(): iterable
    {
        $missions = Mission::query()->with(['tiers:id,raison_sociale,sigle', 'responsable:id,name'])
            ->echeantAvant(today()->addDays(10))->orderBy('prochaine_echeance')->limit(40)->get();

        foreach ($missions as $mission) {
            $retard = $mission->enRetard();
            $objet = $mission->echeance_libelle ?: $mission->titre();
            $client = $mission->tiers->nomAffiche();
            // Rappelée à J-3 ; avant, elle est seulement en vue dans « À suivre ».
            $proche = $mission->prochaine_echeance->lte(today()->addDays(3));
            $veille = $mission->prochaine_echeance->copy()->subDay()->setTime(12, 0);

            yield new PointAttention(
                cle: "mission:{$mission->id}:{$mission->prochaine_echeance->format('Ymd')}".($proche ? '' : ':en-vue'),
                titre: "{$client} : {$objet}",
                lien: route('tiers.missions.edit', $mission),
                detail: ($retard ? 'Échéance dépassée depuis le ' : 'À rendre le ').$mission->prochaine_echeance->translatedFormat('l j F')
                    .($mission->responsable ? ', suivi par '.$mission->responsable->name : ''),
                haute: $retard || $mission->prochaine_echeance->lte(today()->addDay()),
                rappelDes: $proche ? $mission->prochaine_echeance->copy()->subDays(3)->startOfDay() : null,
                actions: [ActionProposee::parOutil('tache', 'M’en faire une tâche', 'creer_tache', [
                    'titre' => mb_substr("{$objet} · {$client}", 0, 250),
                    'pole' => 'cabinet',
                    'priorite' => $retard ? 1 : 2,
                    'echeance' => ($veille->isPast() ? now()->setTime(17, 0) : $veille)->toIso8601String(),
                    'interlocuteur' => mb_substr($client, 0, 250),
                ], 'tache')],
                regler: function () use ($mission, $objet): array {
                    $mission->traiterEcheance();
                    AuditLog::noter('mission.echeance_traitee', $mission);

                    return ['ok' => true, 'resume' => "{$objet} : échéance traitée".($mission->prochaine_echeance ? ', la prochaine est le '.$mission->prochaine_echeance->translatedFormat('j F Y') : '').'.'];
                },
                echeance: $mission->prochaine_echeance,
                aVenir: ! $proche,
            );
        }
    }
}

<?php

namespace Modules\PlanDeMatch\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;

/**
 * Projets actifs à l'arrêt (cahier §16 : pas de projet sans prochaine action)
 * et habitudes manquées la veille. Les habitudes sont listées sans être
 * rappelées : le briefing et le rapport du soir s'en chargent.
 */
class PlanASuivre implements SourceDePoints
{
    public function points(): iterable
    {
        foreach (Projet::query()->where('etat', 'actif')->orderBy('prochaine_action_le')->get() as $projet) {
            $signal = $projet->signal();

            if ($signal === 'orange') {
                yield new PointAttention(
                    cle: "projet:{$projet->id}:sans-action",
                    titre: "Projet « {$projet->intitule} » sans prochaine étape datée",
                    lien: route('plan.index'),
                    detail: 'Un projet sans action datée reste un souhait : quelle est la prochaine, et pour quand ?',
                    rappelDes: $projet->updated_at?->copy()->addDays(2),
                    relanceHeures: 168,
                );
            }

            if ($signal === 'rouge') {
                yield new PointAttention(
                    cle: "projet:{$projet->id}:{$projet->prochaine_action_le->format('Ymd')}",
                    titre: "Projet « {$projet->intitule} » : {$projet->prochaine_action}",
                    lien: route('plan.index'),
                    detail: 'Prévu le '.$projet->prochaine_action_le->translatedFormat('j F').', pas encore fait',
                    rappelDes: $projet->prochaine_action_le->copy()->addDay()->startOfDay(),
                    relanceHeures: 96,
                    actions: [ActionProposee::parOutil('tache', 'En faire une tâche pour demain', 'creer_tache', [
                        'titre' => mb_substr((string) $projet->prochaine_action, 0, 250),
                        'pole' => $projet->pole->value,
                        'echeance' => today()->addDay()->setTime(17, 0)->toIso8601String(),
                        'description' => "Projet « {$projet->intitule} ».",
                    ], 'tache')],
                    echeance: $projet->prochaine_action_le,
                );
            }

            if ($signal === 'vert' && $projet->prochaine_action_le->lte(today()->addDays(10))) {
                yield new PointAttention(
                    cle: "projet-proche:{$projet->id}:{$projet->prochaine_action_le->format('Ymd')}",
                    titre: "Projet « {$projet->intitule} » : {$projet->prochaine_action}",
                    lien: route('plan.index'),
                    detail: 'Prévu le '.$projet->prochaine_action_le->translatedFormat('l j F'),
                    echeance: $projet->prochaine_action_le,
                    aVenir: true,
                );
            }
        }

        $manquees = Routine::query()->orderBy('heure_debut')->get()
            ->filter(fn (Routine $r): bool => $r->estPrevueLe(today()) && $r->aManqueHier() && ! $r->estFaiteLe(today()));

        foreach ($manquees as $routine) {
            yield new PointAttention(
                cle: "routine:{$routine->id}:".today()->format('Ymd'),
                titre: $routine->intitule,
                lien: route('plan.index'),
                detail: 'Manquée la dernière fois : ne jamais manquer deux fois de suite'.($routine->creneau() ? ' ('.$routine->creneau().')' : ''),
                actions: [ActionProposee::parOutil('pointer', 'C’est fait aujourd’hui', 'pointer_routine', ['id' => $routine->id, 'fait' => true])],
                echeance: today(),
            );
        }
    }
}

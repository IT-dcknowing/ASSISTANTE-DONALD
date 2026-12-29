<?php

namespace Modules\PlanDeMatch\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\PlanDeMatch\Models\Objectif;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;

class ConsulterPlan implements OutilDonalde
{
    public function nom(): string
    {
        return 'consulter_plan';
    }

    public function description(): string
    {
        return 'Plan de match : objectifs, projets (prochaine action, état) et routines (créneau, chaîne de jours), avec leur identifiant. À utiliser avant d’en modifier ou d’en supprimer, et pour « où en sont mes projets ? ».';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $pole = $parametres['pole'] ?? null;
        $objectifs = Objectif::query()->when($pole, fn ($q) => $q->where('pole', $pole))->orderBy('pole')->get();
        $projets = Projet::query()->when($pole, fn ($q) => $q->where('pole', $pole))->orderBy('prochaine_action_le')->get();
        $routines = Routine::query()->when($pole, fn ($q) => $q->where('pole', $pole))->orderBy('heure_debut')->get();

        return [
            'ok' => true,
            'resume' => "{$objectifs->count()} objectif(s), {$projets->count()} projet(s), {$routines->count()} routine(s).",
            'objectifs' => $objectifs->map(fn (Objectif $o): array => ['id' => $o->id, 'pole' => $o->pole->value, 'intitule' => $o->intitule, 'indicateur' => $o->indicateur, 'echeance' => $o->echeance?->toDateString(), 'etat' => $o->etat])->all(),
            'projets' => $projets->map(fn (Projet $p): array => ['id' => $p->id, 'objectif_id' => $p->objectif_id, 'pole' => $p->pole->value, 'intitule' => $p->intitule, 'prochaine_action' => $p->prochaine_action, 'prochaine_action_le' => $p->prochaine_action_le?->toDateString(), 'responsable' => $p->responsable, 'budget' => $p->budget, 'etat' => $p->etat, 'signal' => $p->signal()])->all(),
            'routines' => $routines->map(fn (Routine $r): array => ['id' => $r->id, 'pole' => $r->pole->value, 'intitule' => $r->intitule, 'frequence' => $r->frequence, 'jours' => $r->jours, 'creneau' => $r->creneau(), 'etat' => $r->etat, 'chaine' => $r->chaine()])->all(),
        ];
    }
}

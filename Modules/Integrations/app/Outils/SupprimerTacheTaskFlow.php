<?php

namespace Modules\Integrations\Outils;

use Illuminate\Support\Str;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\SuppressionFlow;
use Modules\Integrations\Services\TachesDesDeuxCotes;

class SupprimerTacheTaskFlow implements OutilDonalde
{
    public function __construct(private TaskFlow $taskFlow, private SuppressionFlow $suppression, private TachesDesDeuxCotes $deuxCotes) {}

    public function nom(): string
    {
        return 'supprimer_tache_taskflow';
    }

    public function description(): string
    {
        return 'Supprime une tâche de TASKFLOW par son numéro TASKFLOW (pour une tâche de Donalde, même présente dans TASKFLOW, utilise supprimer_tache), en deux temps : le premier appel montre la tâche, le second, après le « oui » de l’utilisateur, supprime. Appelle dès que la suppression est demandée.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'Identifiant de la tâche dans TASKFLOW.'],
            ],
            'required' => ['id'],
        ];
    }

    public function executer(array $parametres): array
    {
        if (! $this->taskFlow->estConfigure()) {
            return ['ok' => false, 'resume' => 'TaskFlow : configuration pas terminée.'];
        }
        if ($this->taskFlow->lectureSeule()) {
            return ['ok' => false, 'resume' => TaskFlow::MESSAGE_LECTURE_SEULE];
        }

        $id = (int) ($parametres['id'] ?? 0);
        if ($id < 1) {
            return ['ok' => false, 'resume' => 'Identifiant de tâche TASKFLOW invalide.'];
        }

        return $this->suppression->traiter(
            ['application' => 'taskflow', 'tache' => $id],
            function () use ($id): string {
                $tache = $this->taskFlow->tache($id);

                return "la tâche TASKFLOW #{$id} « ".Str::limit((string) ($tache['title'] ?? $tache['titre'] ?? 'sans titre'), 120).' »';
            },
            function () use ($id): string {
                $this->taskFlow->supprimerTache($id);

                return "Tâche TASKFLOW #{$id} supprimée".($this->deuxCotes->retireeLaBas($id) ? ', dans Donalde aussi.' : '.');
            },
        );
    }
}

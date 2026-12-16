<?php

namespace Modules\Integrations\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Integrations\Contracts\TaskFlow;

class SupprimerTacheTaskFlow implements OutilDonalde
{
    public function __construct(private TaskFlow $taskFlow) {}

    public function nom(): string
    {
        return 'supprimer_tache_taskflow';
    }

    public function description(): string
    {
        return 'Supprime une tâche dans TASKFLOW à partir de son identifiant.';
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
            return ['ok' => false, 'resume' => "TASKFLOW n'est pas encore connecté."];
        }

        $this->taskFlow->supprimerTache($parametres['id']);

        return ['ok' => true, 'resume' => "Tâche TASKFLOW #{$parametres['id']} supprimée."];
    }
}

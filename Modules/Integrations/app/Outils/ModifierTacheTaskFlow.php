<?php

namespace Modules\Integrations\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Integrations\Contracts\TaskFlow;

class ModifierTacheTaskFlow implements OutilDonalde
{
    public function __construct(private TaskFlow $taskFlow) {}

    public function nom(): string
    {
        return 'modifier_tache_taskflow';
    }

    public function description(): string
    {
        return 'Met à jour une tâche existante dans TASKFLOW (titre, statut, échéance, priorité, description, assignation).';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'Identifiant de la tâche dans TASKFLOW.'],
                'title' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'status' => ['type' => 'string', 'description' => 'Ex. open, in_progress, done, cancelled'],
                'due_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'urgent']],
            ],
            'required' => ['id'],
        ];
    }

    public function executer(array $parametres): array
    {
        if (! $this->taskFlow->estConfigure()) {
            return ['ok' => false, 'resume' => "TASKFLOW n'est pas encore connecté."];
        }

        $id = (int) ($parametres['id'] ?? 0);
        if ($id < 1) {
            return ['ok' => false, 'resume' => 'Identifiant de tâche TASKFLOW invalide.'];
        }
        unset($parametres['id']);
        $tache = $this->taskFlow->modifierTache($id, $parametres);

        return ['ok' => true, 'resume' => "Tâche TASKFLOW #{$id} mise à jour.", 'tache' => $tache];
    }
}

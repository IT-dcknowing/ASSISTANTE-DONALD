<?php

namespace Modules\Integrations\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Integrations\Contracts\TaskFlow;

class CreerTacheTaskFlow implements OutilDonalde
{
    public function __construct(private TaskFlow $taskFlow) {}

    public function nom(): string
    {
        return 'creer_tache_taskflow';
    }

    public function description(): string
    {
        return 'Crée une nouvelle tâche dans TASKFLOW (cabinet). Utilise cet outil dès que l’utilisateur demande d’ajouter ou d’assigner une tâche dans TASKFLOW.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => 'Titre de la tâche.'],
                'description' => ['type' => 'string', 'description' => 'Description ou consignes de la tâche.'],
                'due_date' => ['type' => 'string', 'description' => 'Date d’échéance (YYYY-MM-DD).'],
                'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'urgent'], 'description' => 'Priorité.'],
                'client_id' => ['type' => 'integer', 'description' => 'Identifiant du client dans TASKFLOW (facultatif).'],
                'assignee_id' => ['type' => 'integer', 'description' => 'Identifiant du collaborateur assigné (facultatif).'],
            ],
            'required' => ['title'],
        ];
    }

    public function executer(array $parametres): array
    {
        if (! $this->taskFlow->estConfigure()) {
            return ['ok' => false, 'resume' => "TASKFLOW n'est pas encore connecté."];
        }

        $tache = $this->taskFlow->creerTache(array_filter($parametres, fn ($v): bool => $v !== null && $v !== ''));

        return [
            'ok' => true,
            'resume' => 'Tâche créée dans TASKFLOW : '.($tache['title'] ?? $parametres['title']),
            'tache' => $tache,
        ];
    }
}

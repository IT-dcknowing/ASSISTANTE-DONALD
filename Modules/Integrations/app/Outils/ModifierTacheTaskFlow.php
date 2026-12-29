<?php

namespace Modules\Integrations\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\TachesDesDeuxCotes;

class ModifierTacheTaskFlow implements OutilDonalde
{
    public function __construct(private TaskFlow $taskFlow, private ContexteOutils $contexte, private TachesDesDeuxCotes $deuxCotes) {}

    public function nom(): string
    {
        return 'modifier_tache_taskflow';
    }

    public function description(): string
    {
        return 'Met à jour une tâche de TASKFLOW par son numéro TASKFLOW, obtenu avec consulter_taskflow (titre, statut, échéance, priorité, description). Pour une tâche de Donalde, même présente dans TASKFLOW, utilise mettre_a_jour_tache.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'Identifiant de la tâche dans TASKFLOW.'],
                'title' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => ['open', 'in_progress', 'review', 'done'], 'description' => 'open : à faire, in_progress : en cours, review : à valider, done : terminée'],
                'due_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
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

        if ($this->contexte->ordreDuProprietaire() === null) {
            return ['ok' => false, 'resume' => 'Une tâche TASKFLOW ne se modifie que sur l’ordre du propriétaire, dans la discussion.'];
        }

        $id = (int) ($parametres['id'] ?? 0);
        if ($id < 1) {
            return ['ok' => false, 'resume' => 'Identifiant de tâche TASKFLOW invalide.'];
        }
        $champs = array_filter(array_intersect_key($parametres, array_flip(['title', 'description', 'status', 'due_date', 'priority'])), filled(...));
        if ($champs === []) {
            return ['ok' => false, 'resume' => 'Rien à modifier : indique au moins un champ.'];
        }
        $tache = $this->taskFlow->modifierTache($id, $champs);
        $aussiIci = $this->deuxCotes->modifieeLaBas($id, $tache);

        return ['ok' => true, 'resume' => "Tâche TASKFLOW #{$id} mise à jour".($aussiIci ? ', dans Donalde aussi.' : '.'), 'tache' => $tache];
    }
}

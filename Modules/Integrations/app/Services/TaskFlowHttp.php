<?php

namespace Modules\Integrations\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Contracts\TaskFlow;
use RuntimeException;

class TaskFlowHttp implements TaskFlow
{
    public function estConfigure(): bool
    {
        return filled(config('integrations.applications.taskflow.url')) && filled(config('integrations.applications.taskflow.jeton'));
    }

    public function tachesOuvertes(?string $recherche = null): array
    {
        if (! $this->estConfigure()) {
            return [];
        }

        $params = array_filter(['status' => 'open', 'search' => $recherche], fn ($v): bool => filled($v));
        $donnees = $this->client()->get('/api/tasks', $params)->throw()->json('data', []);

        return array_values(array_map(fn (array $tache): array => [
            'id' => $tache['id'] ?? null,
            'titre' => (string) ($tache['title'] ?? $tache['titre'] ?? ''),
            'description' => $tache['description'] ?? null,
            'echeance' => $tache['due_date'] ?? $tache['echeance'] ?? null,
            'priorite' => $tache['priority'] ?? $tache['priorite'] ?? null,
            'statut' => $tache['status'] ?? $tache['statut'] ?? null,
            'client' => $tache['client']['name'] ?? $tache['client'] ?? null,
            'assigne_a' => $tache['assignee']['name'] ?? $tache['assigne_a'] ?? null,
        ], $donnees));
    }

    public function creerTache(array $donnees): array
    {
        $reponse = $this->client()->post('/api/tasks', $donnees)->throw()->json();
        $tache = $reponse['data'] ?? $reponse;
        AuditLog::noter('taskflow.tache_creee', details: ['id' => $tache['id'] ?? null, 'titre' => $donnees['title'] ?? $donnees['titre'] ?? null], acteur: 'donalde');

        return is_array($tache) ? $tache : [];
    }

    public function modifierTache(int|string $id, array $donnees): array
    {
        $reponse = $this->client()->put('/api/tasks/'.rawurlencode((string) $id), $donnees)->throw()->json();
        $tache = $reponse['data'] ?? $reponse;
        AuditLog::noter('taskflow.tache_modifiee', details: ['id' => $id], acteur: 'donalde');

        return is_array($tache) ? $tache : [];
    }

    public function tache(int|string $id): array
    {
        $reponse = $this->client()->get('/api/tasks/'.rawurlencode((string) $id))->throw()->json();
        $tache = $reponse['data'] ?? $reponse;

        return is_array($tache) ? $tache : [];
    }

    public function supprimerTache(int|string $id): bool
    {
        $reponse = $this->client()->delete('/api/tasks/'.rawurlencode((string) $id))->throw();
        if (! $reponse->successful()) {
            throw new RuntimeException('TASKFLOW n’a pas confirmé la suppression.');
        }
        AuditLog::noter('taskflow.tache_supprimee', details: ['id' => $id], acteur: 'donalde');

        return true;
    }

    private function client(): PendingRequest
    {
        return Http::withToken((string) config('integrations.applications.taskflow.jeton'))
            ->baseUrl(rtrim((string) config('integrations.applications.taskflow.url'), '/'))
            ->withoutRedirecting()
            ->acceptJson()
            ->timeout(15);
    }
}

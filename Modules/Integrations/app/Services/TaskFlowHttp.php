<?php

namespace Modules\Integrations\Services;

use Modules\Core\Models\AuditLog;
use Modules\Integrations\Contracts\TaskFlow;

/**
 * TASKFLOW par son API /api/donald. Tout passe par {@see ClientFlow} : HTTPS
 * obligatoire, aucune redirection suivie, écritures notées au journal.
 */
class TaskFlowHttp implements TaskFlow
{
    use LitTaskFlow;

    private const PAR_PAGE = 200;

    private const PAGES_MAX = 25;

    public function __construct(private ClientFlow $flow) {}

    public function estConfigure(): bool
    {
        return $this->flow->estConfiguree('taskflow');
    }

    public function lectureSeule(): bool
    {
        return false;
    }

    public function joignableIci(): bool
    {
        return $this->flow->joignableIci('taskflow');
    }

    public function tachesOuvertes(?string $recherche = null): array
    {
        if (! $this->estConfigure()) {
            return [];
        }

        $reponse = $this->flow->executer('taskflow', 'GET', '/api/donald/tasks', array_filter(
            ['status' => 'open', 'q' => $recherche, 'per_page' => 100],
            fn (mixed $v): bool => filled($v),
        ));

        return $this->normaliserTaches($reponse['data'] ?? []);
    }

    public function tachesDeLaPeriode(string $du, string $au): array
    {
        [$lignes, $complet] = $this->toutesLesPages('/api/donald/tasks', ['completed_from' => $du, 'completed_to' => $au]);

        return ['taches' => $this->normaliserTaches($lignes), 'complet' => $complet];
    }

    public function employes(): array
    {
        [$lignes] = $this->toutesLesPages('/api/donald/employees');

        return $this->normaliserEmployes($lignes);
    }

    public function creerTache(array $donnees): array
    {
        $tache = $this->fiche($this->flow->executer('taskflow', 'POST', '/api/donald/tasks', $donnees));
        AuditLog::noter('taskflow.tache_creee', details: ['id' => $tache['id'] ?? null, 'titre' => $donnees['title'] ?? null], acteur: 'donalde');

        return $tache;
    }

    public function modifierTache(int|string $id, array $donnees): array
    {
        return $this->fiche($this->flow->executer('taskflow', 'PUT', $this->chemin($id), $donnees));
    }

    public function tache(int|string $id): array
    {
        return $this->fiche($this->flow->executer('taskflow', 'GET', $this->chemin($id)));
    }

    public function lire(int $id): array
    {
        return $this->normaliserTaches([$this->tache($id)])[0] ?? throw new LiaisonFlowImpossible('TASKFLOW a rendu une tâche illisible');
    }

    public function supprimerTache(int|string $id): bool
    {
        // L'accord du propriétaire est contrôlé avant : par SuppressionFlow, ou par la
        // suppression de la tâche liée dans Donalde (TachesDesDeuxCotes).
        $this->flow->executer('taskflow', 'DELETE', $this->chemin($id), suppressionConfirmee: true);

        return true;
    }

    public function ecrireA(int $employeId, string $message): void
    {
        $this->flow->executer('taskflow', 'POST', "/api/donald/employees/{$employeId}/messages", ['message' => $message]);
    }

    private function chemin(int|string $id): string
    {
        return '/api/donald/tasks/'.(int) $id;
    }

    /**
     * @param  array<string, mixed>  $reponse
     * @return array<string, mixed>
     */
    private function fiche(array $reponse): array
    {
        return is_array($reponse['data'] ?? null) ? $reponse['data'] : $reponse;
    }

    /**
     * @param  array<string, mixed>  $filtres
     * @return array{0: list<mixed>, 1: bool} Les lignes, et si toutes les pages ont été lues
     */
    private function toutesLesPages(string $chemin, array $filtres = []): array
    {
        $lignes = [];
        for ($page = 1; $page <= self::PAGES_MAX; $page++) {
            $reponse = $this->flow->executer('taskflow', 'GET', $chemin, [...$filtres, 'per_page' => self::PAR_PAGE, 'page' => $page]);
            array_push($lignes, ...array_values((array) ($reponse['data'] ?? [])));

            if ($page >= (int) ($reponse['meta']['last_page'] ?? $reponse['last_page'] ?? 1)) {
                return [$lignes, true];
            }
        }

        return [$lignes, false];
    }
}

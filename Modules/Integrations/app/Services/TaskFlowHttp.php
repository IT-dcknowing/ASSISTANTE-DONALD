<?php

namespace Modules\Integrations\Services;

use Illuminate\Support\Str;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Contracts\TaskFlow;

/**
 * TASKFLOW par son API /api/donald. Tout passe par {@see ClientFlow} : HTTPS
 * obligatoire, aucune redirection suivie, écritures notées au journal.
 */
class TaskFlowHttp implements TaskFlow
{
    private const PAR_PAGE = 200;

    private const PAGES_MAX = 25;

    public function __construct(private ClientFlow $flow) {}

    public function estConfigure(): bool
    {
        return $this->flow->estConfiguree('taskflow');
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

        $employes = [];
        foreach ($lignes as $ligne) {
            if (! is_array($ligne) || (int) ($ligne['id'] ?? 0) < 1) {
                continue;
            }
            $employes[] = [
                'id' => (int) $ligne['id'],
                'nom' => $this->texte($ligne['name'] ?? null, 120) ?? 'Sans nom',
                'email' => $this->texte($ligne['email'] ?? null, 190),
                'service' => $this->texte($ligne['department'] ?? null, 120),
                'actif' => (bool) ($ligne['active'] ?? true),
                'soi' => ($ligne['self'] ?? false) === true,
            ];
        }

        return $employes;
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

    public function supprimerTache(int|string $id): bool
    {
        // L'accord du propriétaire est contrôlé par SuppressionFlow, qui seul appelle cette méthode.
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

    /**
     * Les textes viennent des collaborateurs : ils sont raccourcis, sur une ligne,
     * et les descriptions restent dans TASKFLOW.
     *
     * @return list<array{id: int, titre: string, statut: string, statut_libelle: ?string, priorite: ?string, debut: ?string, echeance: ?string, terminee_le: ?string, creee_le: ?string, client: ?string, projet: ?string, responsables: list<array{id: int, nom: string}>}>
     */
    private function normaliserTaches(mixed $lignes): array
    {
        $taches = [];
        foreach (is_array($lignes) ? $lignes : [] as $ligne) {
            if (! is_array($ligne) || (int) ($ligne['id'] ?? 0) < 1) {
                continue;
            }

            $responsables = [];
            foreach ((array) ($ligne['assignees'] ?? []) as $personne) {
                if (is_array($personne) && (int) ($personne['id'] ?? 0) > 0) {
                    $responsables[(int) $personne['id']] = ['id' => (int) $personne['id'], 'nom' => $this->texte($personne['name'] ?? null, 120) ?? 'Sans nom'];
                }
            }

            $taches[] = [
                'id' => (int) $ligne['id'],
                'titre' => $this->texte($ligne['title'] ?? null, 160) ?? 'Sans titre',
                'statut' => in_array($ligne['status'] ?? null, ['open', 'in_progress', 'review', 'done'], true) ? $ligne['status'] : 'open',
                'statut_libelle' => $this->texte($ligne['status_label'] ?? null, 60),
                'priorite' => $this->texte($ligne['priority'] ?? null, 20),
                'debut' => $this->jour($ligne['start_date'] ?? null),
                'echeance' => $this->jour($ligne['due_date'] ?? null),
                'terminee_le' => $this->jour($ligne['completed_on'] ?? null),
                'creee_le' => $this->jour($ligne['created_at'] ?? null),
                'client' => $this->texte($ligne['client'] ?? null, 120),
                'projet' => $this->texte($ligne['project'] ?? null, 120),
                'responsables' => array_values($responsables),
            ];
        }

        return $taches;
    }

    private function texte(mixed $valeur, int $max): ?string
    {
        if (! is_scalar($valeur) || trim((string) $valeur) === '') {
            return null;
        }

        return Str::limit(Str::squish(strip_tags((string) $valeur)), $max);
    }

    private function jour(mixed $valeur): ?string
    {
        return is_string($valeur) && preg_match('/^\d{4}-\d{2}-\d{2}/', $valeur, $m) === 1 ? $m[0] : null;
    }
}

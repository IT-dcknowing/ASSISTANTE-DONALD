<?php

namespace Modules\Integrations\Services;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use LogicException;
use Modules\Integrations\Contracts\TaskFlow;

/**
 * TASKFLOW lu directement dans sa base, sans rien installer chez lui. Mêmes règles
 * que son API pour Donalde : une seule société, celle du compte relié ; ni tâches
 * privées, ni corbeille. Écrire ici contournerait ses notifications et son
 * historique : c'est refusé.
 */
class TaskFlowBase implements TaskFlow
{
    use LitTaskFlow;

    /**
     * Tout ce qui est lu, et rien d'autre. Sert aussi à écrire les droits MySQL
     * (docs/TASKFLOW-LECTURE-DIRECTE.md).
     */
    public const COLONNES = [
        'users' => ['id', 'company_id', 'name', 'email', 'status'],
        'roles' => ['id', 'name'],
        'role_user' => ['user_id', 'role_id'],
        'employee_details' => ['user_id', 'department_id'],
        'teams' => ['id', 'team_name'],
        'tasks' => ['id', 'company_id', 'heading', 'priority', 'start_date', 'due_date', 'completed_on', 'created_at', 'deleted_at', 'is_private', 'project_id', 'board_column_id', 'responsible_id'],
        'task_users' => ['task_id', 'user_id'],
        'taskboard_columns' => ['id', 'company_id', 'column_name', 'slug'],
        'projects' => ['id', 'project_name', 'client_id'],
        'client_details' => ['user_id', 'company_name'],
    ];

    private const TACHES_MAX = 5000;

    private const EMPLOYES_MAX = 2000;

    /** @var array{id: int, nom: string, societe: int}|null */
    private ?array $compte = null;

    public function __construct(private BaseFlow $base) {}

    public function estConfigure(): bool
    {
        return $this->base->estConfiguree('taskflow');
    }

    public function lectureSeule(): bool
    {
        return true;
    }

    public function tachesOuvertes(?string $recherche = null): array
    {
        if (! $this->estConfigure()) {
            return [];
        }

        return $this->base->lire('taskflow', fn (Connection $base): array => $this->taches(
            $base,
            $this->requete($base)
                ->where(fn (Builder $r) => $this->ouvertes($r))
                ->when(filled($recherche), fn (Builder $r) => $r->where('tasks.heading', 'like', '%'.addcslashes((string) $recherche, '%_\\').'%'))
                ->limit(100),
        ));
    }

    public function tachesDeLaPeriode(string $du, string $au): array
    {
        return $this->base->lire('taskflow', function (Connection $base) use ($du, $au): array {
            $taches = $this->taches($base, $this->requete($base)
                ->where(fn (Builder $r) => $r
                    ->where(fn (Builder $o) => $this->ouvertes($o))
                    ->orWhereBetween('tasks.completed_on', ["{$du} 00:00:00", "{$au} 23:59:59"]))
                ->limit(self::TACHES_MAX + 1));

            return ['taches' => array_slice($taches, 0, self::TACHES_MAX), 'complet' => count($taches) <= self::TACHES_MAX];
        });
    }

    public function employes(): array
    {
        return $this->base->lire('taskflow', function (Connection $base): array {
            $compte = $this->compteRelie($base);

            return $this->normaliserEmployes($base->table('users')
                ->where('users.company_id', $compte['societe'])
                ->where(fn (Builder $r) => $r
                    ->where('users.id', $compte['id'])
                    ->orWhere(fn (Builder $e) => $e
                        ->whereExists(fn (Builder $x) => $this->aLeRole($x, ['employee']))
                        ->whereExists(fn (Builder $x) => $x->select('employee_details.user_id')->from('employee_details')->whereColumn('employee_details.user_id', 'users.id'))))
                ->select(['users.id', 'users.name', 'users.email', 'users.status'])
                ->selectSub(fn (Builder $x) => $x->select('teams.team_name')->from('teams')
                    ->join('employee_details', 'employee_details.department_id', '=', 'teams.id')
                    ->whereColumn('employee_details.user_id', 'users.id')->limit(1), 'department')
                ->orderBy('users.name')->orderBy('users.id')
                ->limit(self::EMPLOYES_MAX)
                ->get()
                ->map(fn (object $u): array => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'department' => $u->department,
                    'active' => $u->status === 'active',
                    'self' => (int) $u->id === $compte['id'],
                ]));
        });
    }

    /** Nom du compte relié, pour le contrôle. */
    public function nomDuCompte(): string
    {
        return $this->base->lire('taskflow', fn (Connection $base): string => $this->compteRelie($base)['nom']);
    }

    public function tache(int|string $id): array
    {
        return $this->base->lire('taskflow', fn (Connection $base): array => $this->taches($base, $this->requete($base)->where('tasks.id', (int) $id))[0]
            ?? throw new LectureFlowImpossible('cette tâche n’existe pas ou n’est pas visible'));
    }

    public function creerTache(array $donnees): array
    {
        throw new LogicException(self::MESSAGE_LECTURE_SEULE);
    }

    public function modifierTache(int|string $id, array $donnees): array
    {
        throw new LogicException(self::MESSAGE_LECTURE_SEULE);
    }

    public function supprimerTache(int|string $id): bool
    {
        throw new LogicException(self::MESSAGE_LECTURE_SEULE);
    }

    public function ecrireA(int $employeId, string $message): void
    {
        throw new LogicException(self::MESSAGE_LECTURE_SEULE);
    }

    private function requete(Connection $base): Builder
    {
        return $base->table('tasks')
            ->leftJoin('taskboard_columns as colonne', 'colonne.id', '=', 'tasks.board_column_id')
            ->leftJoin('projects', 'projects.id', '=', 'tasks.project_id')
            ->leftJoin('users as client', 'client.id', '=', 'projects.client_id')
            ->leftJoin('users as responsable', 'responsable.id', '=', 'tasks.responsible_id')
            ->where('tasks.company_id', $this->compteRelie($base)['societe'])
            ->where('tasks.is_private', 0)
            ->whereNull('tasks.deleted_at')
            ->select([
                'tasks.id', 'tasks.heading', 'tasks.priority', 'tasks.start_date', 'tasks.due_date', 'tasks.completed_on', 'tasks.created_at',
                'colonne.slug', 'colonne.column_name', 'projects.project_name',
                'client.name as client_nom', 'responsable.id as responsable_id', 'responsable.name as responsable_nom',
            ])
            ->selectSub(fn (Builder $x) => $x->select('client_details.company_name')->from('client_details')
                ->whereColumn('client_details.user_id', 'projects.client_id')->limit(1), 'client_societe')
            ->orderByRaw('tasks.due_date is null, tasks.due_date')
            ->orderBy('tasks.id');
    }

    /** Une tâche sans colonne n'est pas terminée. */
    private function ouvertes(Builder $requete): void
    {
        $requete->whereNull('colonne.slug')->orWhere('colonne.slug', '!=', 'completed');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function taches(Connection $base, Builder $requete): array
    {
        $lignes = $requete->get();
        $assignes = $lignes->pluck('id')->chunk(500)->flatMap(fn (Collection $ids) => $base->table('task_users')
            ->join('users', 'users.id', '=', 'task_users.user_id')
            ->whereIn('task_users.task_id', $ids->all())
            ->orderBy('users.name')
            ->get(['task_users.task_id', 'users.id', 'users.name']))->groupBy('task_id');

        return $this->normaliserTaches($lignes->map(function (object $t) use ($assignes): array {
            $personnes = $assignes->get($t->id)?->map(fn (object $u): array => ['id' => $u->id, 'name' => $u->name])->all() ?? [];
            // Sans assigné, la personne responsable compte comme telle.
            if ($personnes === [] && $t->responsable_id !== null) {
                $personnes = [['id' => $t->responsable_id, 'name' => $t->responsable_nom]];
            }

            return [
                'id' => $t->id,
                'title' => $t->heading,
                'status' => match ($t->slug) {
                    'completed' => 'done',
                    'waiting_approval' => 'review',
                    'incomplete', 'to_do', null => 'open',
                    default => 'in_progress',
                },
                'status_label' => $t->column_name,
                'priority' => $t->priority,
                'start_date' => $t->start_date,
                'due_date' => $t->due_date,
                'completed_on' => $t->completed_on,
                'created_at' => $t->created_at,
                'project' => $t->project_name,
                'client' => $t->client_societe ?? $t->client_nom,
                'assignees' => $personnes,
            ];
        })->all());
    }

    /**
     * Le compte relié fixe la société lue. Mêmes refus que l'accès installé dans TASKFLOW.
     *
     * @return array{id: int, nom: string, societe: int}
     */
    private function compteRelie(Connection $base): array
    {
        if ($this->compte !== null) {
            return $this->compte;
        }

        $numero = $this->base->compte('taskflow');
        $compte = $base->table('users')->where('users.id', $numero)
            ->whereExists(fn (Builder $x) => $this->aLeRole($x, ['admin', 'employee']))
            ->first(['users.id', 'users.name', 'users.company_id', 'users.status']);

        if ($compte === null || $compte->status !== 'active' || (int) $compte->company_id < 1) {
            throw new LectureFlowImpossible("le compte numéro {$numero} est absent, désactivé, sans société ou n’est pas un employé");
        }

        return $this->compte = ['id' => (int) $compte->id, 'nom' => $this->texte($compte->name, 120) ?? 'Sans nom', 'societe' => (int) $compte->company_id];
    }

    /**
     * @param  list<string>  $roles
     */
    private function aLeRole(Builder $requete, array $roles): void
    {
        $requete->select('role_user.user_id')->from('role_user')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->whereColumn('role_user.user_id', 'users.id')
            ->whereIn('roles.name', $roles);
    }
}

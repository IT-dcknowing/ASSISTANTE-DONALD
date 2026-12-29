<?php

namespace App\Http\Controllers\Api;

use App\Events\TaskEvent;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskboardColumn;
use App\Models\User;
use App\Models\UserChat;
use App\Scopes\ActiveScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * API de Donalde : tâches et collaborateurs de la société du compte relié.
 * Chaque champ lu ou écrit est nommé ici ; rien d'autre ne sort ni n'entre
 * (ni salaires, ni clients, ni mots de passe, ni rôles).
 */
class DonaldeController extends Controller
{
    private const PAR_PAGE_MAX = 200;

    public function capabilities(): JsonResponse
    {
        return response()->json([
            'application' => 'TASKFLOW',
            'droits' => array_values((array) config('donalde.droits')),
            'ressources' => [
                'tasks' => [
                    'filtres' => ['q', 'status=open', 'assignee_id', 'completed_from', 'completed_to', 'page', 'per_page'],
                    'champs_modifiables' => ['title', 'description', 'status', 'priority', 'due_date', 'assignee_ids'],
                    'status' => ['open', 'in_progress', 'review', 'done'],
                    'priority' => ['low', 'medium', 'high'],
                ],
                'employees' => ['actions' => ['POST employees/{id}/messages : message']],
            ],
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $page = User::withoutGlobalScope(ActiveScope::class)
            ->where(fn (Builder $r) => $this->collaborateurs($r))
            ->with('employeeDetail.department')
            ->orderBy('name')
            ->paginate($this->parPage($request));

        return $this->paginee($page, fn (User $u): array => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'department' => $u->employeeDetail?->department?->team_name,
            'active' => $u->status === 'active',
            // Le compte au nom duquel Donalde agit.
            'self' => $u->id === auth()->id(),
        ]);
    }

    /**
     * status=open : tâches ouvertes seulement.
     * completed_from + completed_to : tâches ouvertes, plus celles terminées entre ces dates.
     */
    public function tasks(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['open'])],
            'assignee_id' => ['nullable', 'integer'],
            'completed_from' => ['nullable', 'date_format:Y-m-d', 'required_with:completed_to'],
            'completed_to' => ['nullable', 'date_format:Y-m-d', 'required_with:completed_from'],
        ]);

        $terminee = $this->colonne('completed')?->id;

        $requete = $this->requete()
            ->when($filtres['q'] ?? null, fn (Builder $r, string $q) => $r->where('heading', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->when($filtres['assignee_id'] ?? null, fn (Builder $r, $id) => $r->whereHas('users', fn (Builder $u) => $u->where('users.id', $id)));

        if (isset($filtres['completed_from'])) {
            $requete->where(fn (Builder $r) => $r
                ->where(fn (Builder $o) => $this->ouvertes($o, $terminee))
                ->orWhereBetween('completed_on', [$filtres['completed_from'].' 00:00:00', $filtres['completed_to'].' 23:59:59']));
        } elseif (($filtres['status'] ?? null) === 'open') {
            $requete->where(fn (Builder $o) => $this->ouvertes($o, $terminee));
        }

        $page = $requete->orderByRaw('due_date IS NULL, due_date')->orderBy('id')->paginate($this->parPage($request));

        return $this->paginee($page, fn (Task $t): array => $this->resume($t));
    }

    public function show(int $id): JsonResponse
    {
        $tache = $this->requete()->findOrFail($id);

        return response()->json(['data' => $this->resume($tache) + ['description' => trim(strip_tags((string) $tache->description))]]);
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate($this->regles(true));
        $colonne = $this->colonneVoulue($donnees['status'] ?? 'open');

        $tache = DB::transaction(function () use ($donnees, $colonne): Task {
            $tache = new Task;
            $this->remplir($tache, $donnees);
            $tache->priority = $donnees['priority'] ?? 'medium';
            $tache->start_date = now()->toDateString();
            $tache->estimate_hours = 0;
            $tache->estimate_minutes = 0;
            $tache->column_priority = 0;
            $tache->is_private = 0;
            $tache->billable = 0;
            $tache->save();

            // L'observateur de création impose la colonne par défaut de la société.
            if ($colonne !== null && isset($donnees['status']) && $tache->board_column_id != $colonne->id) {
                $tache->board_column_id = $colonne->id;
                $this->enregistrer($tache);
            }
            $tache->users()->sync($donnees['assignee_ids'] ?? []);

            return $tache;
        });

        $this->prevenir($tache, $donnees['assignee_ids'] ?? []);

        return response()->json(['data' => $this->resume($this->requete()->findOrFail($tache->id))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $donnees = $request->validate($this->regles(false));
        $tache = $this->requete()->findOrFail($id);
        $avant = $tache->users->pluck('id')->all();

        DB::transaction(function () use ($tache, $donnees): void {
            $this->remplir($tache, $donnees);
            if (isset($donnees['status']) && $donnees['status'] !== $this->statut($tache)) {
                $colonne = $this->colonneVoulue($donnees['status']);
                abort_if($colonne === null, 422, 'Ce statut n’existe pas dans le tableau de TASKFLOW.');
                $tache->board_column_id = $colonne->id;
            }
            if ($tache->isDirty()) {
                $this->enregistrer($tache);
            }
            if (isset($donnees['assignee_ids'])) {
                $tache->users()->sync($donnees['assignee_ids']);
            }
        });

        $this->prevenir($tache, array_diff($donnees['assignee_ids'] ?? [], $avant));

        return response()->json(['data' => $this->resume($this->requete()->findOrFail($id))]);
    }

    /**
     * Mise à la corbeille : la tâche reste récupérable en base (deleted_at).
     */
    public function destroy(int $id): JsonResponse
    {
        $this->requete()->findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Message interne, dans la messagerie de TASKFLOW, à un collaborateur actif.
     * Il ne peut pas partir vers un client.
     */
    public function message(Request $request, int $id): JsonResponse
    {
        $donnees = $request->validate(['message' => ['required', 'string', 'max:4000']]);
        $destinataire = User::query()->where('status', 'active')->where(fn (Builder $r) => $this->collaborateurs($r))->findOrFail($id);
        abort_if($destinataire->id === auth()->id(), 422, 'Destinataire invalide.');

        // Mêmes colonnes que l'écran de messagerie : user_id est la personne prévenue.
        $message = new UserChat;
        $message->user_one = auth()->id();
        $message->user_id = $destinataire->id;
        $message->from = auth()->id();
        $message->to = $destinataire->id;
        // La messagerie affiche ce texte comme du HTML : il est échappé ici.
        $message->message = e($donnees['message']);
        $message->company_id = $this->societe();

        try {
            $message->save();
        } catch (Throwable $exception) {
            // L'avis par e-mail peut échouer alors que le message est bien arrivé.
            throw_unless($message->exists, $exception);
            Log::warning('donalde.notification', ['message' => $message->id, 'erreur' => $exception->getMessage()]);
        }

        return response()->json(['data' => ['id' => $message->id]], 201);
    }

    /**
     * Tâches de la société, hors tâches privées et modèles récurrents d'autres sociétés.
     */
    private function requete(): Builder
    {
        return Task::query()
            ->where('tasks.company_id', $this->societe())
            ->where('is_private', 0)
            ->with(['users', 'responsible', 'boardColumn', 'project.client.clientDetails']);
    }

    private function ouvertes(Builder $requete, ?int $terminee): void
    {
        $terminee === null
            ? $requete->where('status', '!=', 'completed')
            : $requete->whereNull('board_column_id')->orWhere('board_column_id', '!=', $terminee);
    }

    private function resume(Task $tache): array
    {
        // Sans assigné, la personne responsable compte comme telle.
        $personnes = $tache->users->isNotEmpty() ? $tache->users : collect([$tache->responsible])->filter();
        $client = $tache->project?->client;

        return [
            'id' => $tache->id,
            'title' => $tache->heading,
            'status' => $this->statut($tache),
            'status_label' => $tache->boardColumn?->column_name,
            'priority' => $tache->priority,
            'start_date' => $tache->start_date?->toDateString(),
            'due_date' => $tache->due_date?->toDateString(),
            'completed_on' => $tache->completed_on?->toDateString(),
            'created_at' => $tache->created_at?->toDateString(),
            'project' => $tache->project?->project_name,
            'client' => $client?->clientDetails?->company_name ?? $client?->name,
            'assignees' => $personnes->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])->values()->all(),
        ];
    }

    private function statut(Task $tache): string
    {
        return match ($tache->boardColumn?->slug) {
            'completed' => 'done',
            'waiting_approval' => 'review',
            'incomplete', 'to_do', null => 'open',
            default => 'in_progress',
        };
    }

    private function colonneVoulue(string $statut): ?TaskboardColumn
    {
        return match ($statut) {
            'done' => $this->colonne('completed'),
            'review' => $this->colonne('waiting_approval'),
            'in_progress' => $this->colonne('doing')
                ?? TaskboardColumn::query()->where('company_id', $this->societe())
                    ->whereNotIn('slug', ['incomplete', 'to_do', 'waiting_approval', 'completed'])->orderBy('priority')->first(),
            default => $this->colonne('incomplete'),
        };
    }

    private function colonne(string $slug): ?TaskboardColumn
    {
        return TaskboardColumn::query()->where('company_id', $this->societe())->where('slug', $slug)->first();
    }

    private function regles(bool $creation): array
    {
        return [
            'title' => [$creation ? 'required' : 'sometimes', 'string', 'max:190'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'review', 'done'])],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high'])],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'assignee_ids' => ['sometimes', 'array', 'max:20'],
            // Uniquement des collaborateurs actifs de la même société, jamais un client.
            'assignee_ids.*' => ['integer', 'distinct', function (string $champ, mixed $id, callable $echec): void {
                if (! User::query()->where('status', 'active')->where(fn (Builder $r) => $this->collaborateurs($r))->whereKey($id)->exists()) {
                    $echec('Collaborateur inconnu ou inactif.');
                }
            }],
        ];
    }

    private function remplir(Task $tache, array $donnees): void
    {
        if (isset($donnees['title'])) {
            $tache->heading = trim(strip_tags($donnees['title']));
        }
        if (array_key_exists('description', $donnees)) {
            $tache->description = nl2br(e((string) $donnees['description']));
        }
        if (array_key_exists('due_date', $donnees)) {
            $tache->due_date = $donnees['due_date'] ? Carbon::parse($donnees['due_date']) : null;
        }
        if (isset($donnees['priority'])) {
            $tache->priority = $donnees['priority'];
        }
    }

    /**
     * TaskObserver::updating efface les mentions quand la requête n'en contient pas :
     * elles sont remises en place.
     */
    private function enregistrer(Task $tache): void
    {
        $mentions = $tache->mentionUser()->pluck('users.id')->all();
        $tache->save();
        if ($mentions !== []) {
            $tache->mentionUser()->sync($mentions);
        }
    }

    /**
     * Prévient les nouveaux assignés, comme l'écran de TASKFLOW, mais jamais le client.
     */
    private function prevenir(Task $tache, array $ids): void
    {
        $personnes = User::query()->whereIn('id', array_diff($ids, [auth()->id()]))->get();
        if ($personnes->isEmpty()) {
            return;
        }

        try {
            event(new TaskEvent($tache, $personnes, 'NewTask'));
        } catch (Throwable $exception) {
            // La tâche est enregistrée : une panne de messagerie ne doit pas faire croire l'inverse.
            Log::warning('donalde.notification', ['tache' => $tache->id, 'erreur' => $exception->getMessage()]);
        }
    }

    /**
     * Employés de la société, plus le compte relié même s'il n'a pas de fiche employé.
     */
    private function collaborateurs(Builder $requete): void
    {
        $requete->where('company_id', $this->societe())
            ->where(fn (Builder $r) => $r->where(fn (Builder $e) => $e->onlyEmployee())->orWhere('users.id', auth()->id()));
    }

    private function societe(): int
    {
        return (int) auth()->user()->company_id;
    }

    private function parPage(Request $request): int
    {
        return min(self::PAR_PAGE_MAX, max(1, (int) $request->query('per_page', 50)));
    }

    private function paginee($page, callable $ligne): JsonResponse
    {
        return response()->json([
            'data' => $page->getCollection()->map($ligne)->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}

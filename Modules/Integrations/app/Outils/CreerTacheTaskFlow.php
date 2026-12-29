<?php

namespace Modules\Integrations\Outils;

use Illuminate\Support\Str;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Contracts\TaskFlow;

class CreerTacheTaskFlow implements OutilDonalde
{
    public function __construct(private TaskFlow $taskFlow, private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'creer_tache_taskflow';
    }

    public function description(): string
    {
        return 'Crée une nouvelle tâche dans TASKFLOW (cabinet). Utilise cet outil dès que l’utilisateur demande d’ajouter, d’envoyer ou de confier une tâche à un collaborateur du cabinet. Le collaborateur est prévenu par TASKFLOW.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => 'Titre de la tâche.'],
                'description' => ['type' => 'string', 'description' => 'Description ou consignes de la tâche.'],
                'due_date' => ['type' => 'string', 'description' => 'Date d’échéance (YYYY-MM-DD).'],
                'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high'], 'description' => 'Priorité.'],
                'responsables' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Noms des collaborateurs à qui confier la tâche, tels que l’utilisateur les a dits. Pour l’utilisateur lui-même : « moi ».'],
            ],
            'required' => ['title'],
        ];
    }

    public function executer(array $parametres): array
    {
        if (! $this->taskFlow->estConfigure()) {
            return ['ok' => false, 'resume' => "TASKFLOW n'est pas encore connecté."];
        }
        if ($this->taskFlow->lectureSeule()) {
            return ['ok' => false, 'resume' => TaskFlow::MESSAGE_LECTURE_SEULE];
        }

        if ($this->contexte->ordreDuProprietaire() === null) {
            return ['ok' => false, 'resume' => 'Une tâche ne se crée dans TASKFLOW que sur l’ordre du propriétaire, dans la discussion.'];
        }

        $responsables = [];
        foreach ((array) ($parametres['responsables'] ?? []) as $nom) {
            $trouves = $this->chercher((string) $nom);
            if (count($trouves) !== 1) {
                return [
                    'ok' => false,
                    'resume' => "Aucune tâche créée : « {$nom} » ".($trouves === [] ? 'ne correspond à aucun collaborateur.' : 'correspond à plusieurs collaborateurs, demande lequel.'),
                    'collaborateurs' => array_column($trouves === [] ? $this->actifs() : $trouves, 'nom'),
                ];
            }
            $responsables[$trouves[0]['id']] = $trouves[0]['nom'];
        }

        $tache = $this->taskFlow->creerTache(array_filter([
            'title' => $parametres['title'] ?? null,
            'description' => $parametres['description'] ?? null,
            'due_date' => $parametres['due_date'] ?? null,
            'priority' => $parametres['priority'] ?? null,
            'assignee_ids' => array_keys($responsables),
        ], filled(...)));

        return [
            'ok' => true,
            'resume' => 'Tâche créée dans TASKFLOW : '.($tache['title'] ?? $parametres['title']).($responsables !== [] ? ', confiée à '.implode(', ', $responsables) : ', sans responsable'),
            'tache' => $tache,
        ];
    }

    /**
     * Le nom complet l'emporte sur un prénom partagé.
     *
     * @return list<array{id: int, nom: string}>
     */
    private function chercher(string $nom): array
    {
        $cle = fn (string $texte): string => Str::squish((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($texte))));
        $mots = array_filter(explode(' ', $cle($nom)));
        if ($mots === []) {
            return [];
        }

        if (in_array(implode(' ', $mots), ['moi', 'moi meme', 'me'], true)) {
            return array_values(array_filter($this->actifs(), fn (array $e): bool => $e['soi']));
        }

        $proches = array_values(array_filter($this->actifs(), fn (array $e): bool => array_diff($mots, explode(' ', $cle($e['nom']))) === []));
        $exacts = array_values(array_filter($proches, fn (array $e): bool => count(explode(' ', $cle($e['nom']))) === count($mots)));

        return $exacts !== [] ? $exacts : $proches;
    }

    /**
     * @return list<array{id: int, nom: string}>
     */
    private function actifs(): array
    {
        return array_values(array_filter($this->taskFlow->employes(), fn (array $e): bool => $e['actif']));
    }
}

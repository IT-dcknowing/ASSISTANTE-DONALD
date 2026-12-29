<?php

namespace Modules\Integrations\Services;

use Illuminate\Support\Str;

/**
 * Remet au format de Donalde les lignes de TASKFLOW, lues par son API ou dans sa base.
 */
trait LitTaskFlow
{
    /**
     * @param  iterable<mixed>  $lignes
     * @return list<array{id: int, nom: string, email: ?string, service: ?string, actif: bool, soi: bool}>
     */
    private function normaliserEmployes(iterable $lignes): array
    {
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

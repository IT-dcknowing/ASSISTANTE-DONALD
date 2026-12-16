<?php

namespace Modules\Integrations\Services;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Modules\Core\Models\AuditLog;

/**
 * Client HTTP unifié pour toute la suite Flow (TASKFLOW, SELFLOW, COMPTAFLOW,
 * LEGALFLOW, RH-FLOW, GP-FLOW) : accès complet lecture/écriture/suppression
 * sur les API métier, hors espace super administrateur.
 */
class ClientFlow
{
    /** Correspondance entre noms conviviaux et clés de config. */
    private const ALIAS = [
        'taskflow' => 'taskflow',
        'selflow' => 'cellflow',
        'cellflow' => 'cellflow',
        'comptaflow' => 'contaflow',
        'contaflow' => 'contaflow',
        'legalflow' => 'legalflow',
        'rhflow' => 'rhflow',
        'rh-flow' => 'rhflow',
        'gpflow' => 'gpflow',
        'gp-flow' => 'gpflow',
    ];

    public function estConfiguree(string $application): bool
    {
        $cle = $this->cle($application);
        if ($cle === null) {
            return false;
        }

        return filled(config("integrations.applications.{$cle}.url"))
            && filled(config("integrations.applications.{$cle}.jeton"));
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    public function executer(string $application, string $methode, string $chemin, array $donnees = []): array
    {
        $cle = $this->cle($application);
        if ($cle === null) {
            throw new InvalidArgumentException("Application Flow inconnue : {$application}");
        }

        if (! $this->estConfiguree($application)) {
            throw new InvalidArgumentException("L'application {$application} n'est pas encore connectée (URL ou jeton manquant).");
        }

        $methode = strtoupper($methode);
        $chemin = '/'.ltrim($chemin, '/');
        if (preg_match('/super[-_]?admin|console/i', $chemin)) {
            throw new InvalidArgumentException('Accès super administrateur interdit depuis Donald.');
        }

        $client = Http::withToken((string) config("integrations.applications.{$cle}.jeton"))
            ->baseUrl(rtrim((string) config("integrations.applications.{$cle}.url"), '/'))
            ->acceptJson()
            ->timeout(20);

        $reponse = match ($methode) {
            'GET' => $client->get($chemin, $donnees),
            'POST' => $client->post($chemin, $donnees),
            'PUT' => $client->put($chemin, $donnees),
            'PATCH' => $client->patch($chemin, $donnees),
            'DELETE' => $client->delete($chemin, $donnees),
            default => throw new InvalidArgumentException("Méthode HTTP non supportée : {$methode}"),
        };

        $resultat = $reponse->throw()->json();
        if ($methode !== 'GET') {
            AuditLog::noter('flow.action', details: ['application' => $cle, 'methode' => $methode, 'chemin' => $chemin], acteur: 'donalde');
        }

        return is_array($resultat) ? $resultat : [];
    }

    private function cle(string $application): ?string
    {
        return self::ALIAS[strtolower(trim($application))] ?? null;
    }
}

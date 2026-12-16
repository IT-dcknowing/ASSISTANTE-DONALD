<?php

namespace Modules\Integrations\Outils;

use InvalidArgumentException;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Integrations\Services\ClientFlow;
use Throwable;

/**
 * Permet à Donald d'interroger ou d'agir (lecture, création, modification, suppression)
 * sur n'importe quelle application Flow connectée, hors espace super administrateur.
 */
class AgirApplicationFlow implements OutilDonalde
{
    public function __construct(private ClientFlow $flow) {}

    public function nom(): string
    {
        return 'agir_application_flow';
    }

    public function description(): string
    {
        return 'Interroge ou agit (GET, POST, PUT, PATCH, DELETE) sur les applications du cabinet : TASKFLOW, SELFLOW, COMPTAFLOW, LEGALFLOW, RH-FLOW, GP-FLOW (hors super admin).';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'application' => [
                    'type' => 'string',
                    'enum' => ['taskflow', 'selflow', 'comptaflow', 'legalflow', 'rh-flow', 'gp-flow'],
                    'description' => 'Nom de l’application Flow ciblée.',
                ],
                'methode' => [
                    'type' => 'string',
                    'enum' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
                    'description' => 'Action HTTP : GET (lire), POST (créer), PUT/PATCH (modifier), DELETE (supprimer).',
                ],
                'chemin' => [
                    'type' => 'string',
                    'description' => 'Chemin de l’endpoint API (ex. /api/clients, /api/invoices, /api/employees).',
                ],
                'donnees' => [
                    'type' => 'object',
                    'description' => 'Paramètres de requête (GET) ou corps JSON (POST/PUT/PATCH).',
                ],
            ],
            'required' => ['application', 'methode', 'chemin'],
        ];
    }

    public function executer(array $parametres): array
    {
        $app = (string) ($parametres['application'] ?? '');
        $methode = (string) ($parametres['methode'] ?? 'GET');
        $chemin = (string) ($parametres['chemin'] ?? '');
        $donnees = is_array($parametres['donnees'] ?? null) ? $parametres['donnees'] : [];

        try {
            $resultat = $this->flow->executer($app, $methode, $chemin, $donnees);

            return [
                'ok' => true,
                'resume' => "{$methode} {$chemin} sur {$app} réussi.",
                'donnees' => $resultat,
            ];
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'resume' => $e->getMessage()];
        } catch (Throwable $e) {
            return ['ok' => false, 'resume' => "Erreur {$app} ({$methode} {$chemin}) : ".$e->getMessage()];
        }
    }
}

<?php

namespace Modules\Integrations\Outils;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\SuppressionFlow;
use Throwable;

/**
 * Permet à Donalde d'interroger ou d'agir (lecture, création, modification, suppression)
 * sur n'importe quelle application Flow connectée, hors espace super administrateur.
 */
class AgirApplicationFlow implements OutilDonalde
{
    public function __construct(private ClientFlow $flow, private SuppressionFlow $suppression, private ContexteOutils $contexte, private TaskFlow $taskFlow) {}

    public function nom(): string
    {
        return 'agir_application_flow';
    }

    public function description(): string
    {
        return 'Interroge ou agit (GET, POST, PUT, PATCH, DELETE) sur les applications du cabinet : TASKFLOW, SELFLOW, COMPTAFLOW, LEGALFLOW, RH-FLOW, GP-FLOW (hors administration). Une suppression vise un seul élément par son identifiant et se fait en deux temps : le premier appel montre l’élément, le second, après le « oui » de l’utilisateur, supprime. Appelle dès que la suppression est demandée.';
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

        if (strtolower(trim($app)) === 'taskflow' && $this->taskFlow->lectureSeule()) {
            return ['ok' => false, 'resume' => strtoupper(trim($methode)) === 'GET'
                ? 'TASKFLOW se lit ici avec les outils consulter_taskflow et suivi_equipe.'
                : TaskFlow::MESSAGE_LECTURE_SEULE];
        }

        try {
            ['methode' => $methode, 'chemin' => $chemin, 'donnees' => $donnees] = $this->flow->normaliser($methode, $chemin, $donnees);

            if ($methode !== 'GET' && $this->contexte->ordreDuProprietaire() === null) {
                return ['ok' => false, 'resume' => 'Sans ordre du propriétaire dans la discussion, les applications Flow sont en lecture seule.'];
            }

            if ($this->flow->estDestructive($methode, $chemin, $donnees)) {
                return $this->suppression->traiter(
                    ['application' => $app, 'methode' => $methode, 'chemin' => $chemin, 'donnees' => $donnees],
                    fn (): string => $this->decrire($app, $methode, $chemin, $donnees),
                    function () use ($app, $methode, $chemin, $donnees): string {
                        $this->flow->executer($app, $methode, $chemin, $donnees, suppressionConfirmee: true);

                        return "Suppression effectuée dans {$app} ({$chemin}).";
                    },
                );
            }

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

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function decrire(string $app, string $methode, string $chemin, array $donnees): string
    {
        if ($methode !== 'DELETE') {
            return "données dans {$app} : {$methode} {$chemin}".($donnees === [] ? '' : ' '.Str::limit((string) json_encode($donnees, JSON_UNESCAPED_UNICODE), 300));
        }

        $reponse = $this->flow->executer($app, 'GET', $chemin);
        $fiche = is_array($reponse['data'] ?? null) ? $reponse['data'] : $reponse;
        $details = collect($fiche)
            ->only(['name', 'nom', 'raison_sociale', 'title', 'titre', 'numero', 'number', 'reference', 'libelle', 'total', 'montant', 'date', 'email'])
            ->filter(fn (mixed $v): bool => is_scalar($v) && $v !== '')
            ->map(fn (mixed $v, string $champ): string => $champ.' : '.Str::limit((string) $v, 80))
            ->implode(', ');

        return "{$chemin} dans {$app}".($details !== '' ? " ({$details})" : ' (fiche sans libellé lisible)');
    }
}

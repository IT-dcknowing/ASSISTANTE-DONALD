<?php

namespace Modules\Integrations\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Modules\Core\Models\AuditLog;
use RuntimeException;

/**
 * Client HTTP unifié pour toute la suite Flow (TASKFLOW, SELFLOW, COMPTAFLOW,
 * LEGALFLOW, RH-FLOW, GP-FLOW) : lecture et écriture sur les API métier, hors
 * administration ; suppression d'un élément à la fois, après accord.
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

    private const ZONES_INTERDITES = '#super[-_.]?admin|/(?:admin|administration|console|oauth|sanctum|token|tokens|jetons?|login|logout|register|password|passwords|auth|horizon|telescope|impersonate)(?:/|$)#i';

    public function __construct(private PontFlow $pont) {}

    /** Par son adresse et son jeton, ou par le pont quand elle est sur le même serveur. */
    public function estConfiguree(string $application): bool
    {
        return $this->parAdresse($application) || $this->pont->estConfigure($this->cle($application) ?? '');
    }

    /** L'accès par adresse et jeton, quand il est réglé, passe avant le pont. */
    public function parAdresse(string $application): bool
    {
        $cle = $this->cle($application);
        if ($cle === null) {
            return false;
        }

        return filled(config("integrations.applications.{$cle}.url"))
            && filled(config("integrations.applications.{$cle}.jeton"));
    }

    /** Le site lui-même peut-il joindre l'application, ou seulement la ligne de commande ? */
    public function joignableIci(string $application): bool
    {
        return $this->parAdresse($application) || $this->pont->estPossible();
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @param  bool  $suppressionConfirmee  Vrai seulement après l'accord contrôlé par {@see SuppressionFlow}
     * @return array<string, mixed>
     */
    public function executer(string $application, string $methode, string $chemin, array $donnees = [], bool $suppressionConfirmee = false): array
    {
        $cle = $this->cle($application);
        if ($cle === null) {
            throw new InvalidArgumentException("Application Flow inconnue : {$application}");
        }

        if (! $this->estConfiguree($application)) {
            throw new InvalidArgumentException("L'application {$application} n'est pas encore connectée (URL ou jeton manquant).");
        }

        ['methode' => $methode, 'chemin' => $chemin, 'donnees' => $donnees] = $this->normaliser($methode, $chemin, $donnees);

        if ($this->estDestructive($methode, $chemin, $donnees) && ! $suppressionConfirmee) {
            throw new InvalidArgumentException('Suppression non confirmée par le propriétaire.');
        }

        $reponse = $this->parAdresse($application)
            ? $this->parHttp($application, $cle, $methode, $chemin, $donnees)
            : $this->pont->executer($cle, $methode, $chemin, $donnees);

        $reponse->throw();
        if (! $reponse->successful()) {
            throw new RuntimeException("réponse inattendue ({$reponse->status()}), action non confirmée");
        }

        if ($methode !== 'GET') {
            AuditLog::noter('flow.action', details: ['application' => $cle, 'methode' => $methode, 'chemin' => $chemin], acteur: 'donalde');
        }

        $resultat = $reponse->json();

        return is_array($resultat) ? $resultat : [];
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function parHttp(string $application, string $cle, string $methode, string $chemin, array $donnees): Response
    {
        $url = rtrim((string) config("integrations.applications.{$cle}.url"), '/');
        if (! str_starts_with(strtolower($url), 'https://')) {
            throw new InvalidArgumentException("L'adresse de {$application} doit commencer par https:// dans la console.");
        }

        // Une redirection enverrait le jeton ou l'action ailleurs que prévu.
        $client = Http::withToken((string) config("integrations.applications.{$cle}.jeton"))
            ->baseUrl($url)
            ->withoutRedirecting()
            ->acceptJson()
            ->timeout(20);

        return match ($methode) {
            'GET' => $client->get($chemin, $donnees),
            'POST' => $client->post($chemin, $donnees),
            'PUT' => $client->put($chemin, $donnees),
            'PATCH' => $client->patch($chemin, $donnees),
            'DELETE' => $client->delete($chemin),
        };
    }

    /**
     * N'accepte qu'un chemin d'API simple : pas d'adresse complète, de remontée
     * de dossier, de caractère encodé ni d'espace d'administration.
     *
     * @param  array<string, mixed>  $donnees
     * @return array{methode: string, chemin: string, donnees: array<string, mixed>}
     */
    public function normaliser(string $methode, string $chemin, array $donnees = []): array
    {
        $methode = strtoupper(trim($methode));
        if (! in_array($methode, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException("Méthode HTTP non supportée : {$methode}");
        }

        [$chemin, $requete] = array_pad(explode('?', trim($chemin), 2), 2, null);
        $chemin = str_starts_with($chemin, '/') ? $chemin : '/'.$chemin;
        if ($requete !== null) {
            if ($methode !== 'GET') {
                throw new InvalidArgumentException('Les paramètres d’URL ne sont acceptés qu’en lecture (GET).');
            }
            parse_str($requete, $parametres);
            $donnees = [...$parametres, ...$donnees];
        }

        if (preg_match('#^/api(?:/[A-Za-z0-9_\-]+(?:\.[A-Za-z0-9_\-]+)*)+/?$#D', $chemin) !== 1) {
            throw new InvalidArgumentException('Chemin refusé : il doit être de la forme /api/clients ou /api/clients/12.');
        }
        $chemin = rtrim($chemin, '/');

        if (preg_match(self::ZONES_INTERDITES, $chemin) === 1) {
            throw new InvalidArgumentException('Accès aux espaces d’administration, de connexion et de jetons interdit depuis Donalde.');
        }
        foreach (array_keys($donnees) as $champ) {
            if (strtolower((string) $champ) === '_method') {
                throw new InvalidArgumentException('Le champ _method est interdit : indique la vraie méthode.');
            }
        }

        if ($methode === 'DELETE') {
            if ($donnees !== [] || preg_match('#/(?:\d+|[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}|[0-7][0-9a-hjkmnp-tv-z]{25})$#iD', $chemin) !== 1) {
                throw new InvalidArgumentException('Une suppression vise un seul élément, désigné par son identifiant : /api/clients/12, sans autre donnée.');
            }
        }
        if ($methode === 'GET' && $this->actionDestructive($chemin)) {
            throw new InvalidArgumentException('Cette adresse supprime des données : elle ne peut pas être appelée en lecture.');
        }

        return ['methode' => $methode, 'chemin' => $chemin, 'donnees' => $donnees];
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function estDestructive(string $methode, string $chemin, array $donnees = []): bool
    {
        if ($methode === 'GET') {
            return false;
        }
        if ($methode === 'DELETE' || $this->actionDestructive($chemin)) {
            return true;
        }

        foreach ($donnees as $champ => $valeur) {
            $champ = strtolower((string) $champ);
            if ($champ === 'deleted_at' || (in_array($champ, ['action', 'operation', 'op', 'status', 'statut'], true) && is_string($valeur) && preg_match('/delet|supprim|destroy|purg/i', $valeur) === 1)) {
                return true;
            }
        }

        return false;
    }

    private function actionDestructive(string $chemin): bool
    {
        $mots = strtolower((string) preg_replace('/(?<=[a-z])(?=[A-Z])/', '-', $chemin));

        return preg_match('#[/._-](?:supprimer|supprime|suppression|delete|destroy|remove|efface|effacer|purge|purger|vider|clear|truncate|wipe|reset|flush|bulk)(?:$|[/._-])#', $mots) === 1;
    }

    private function cle(string $application): ?string
    {
        return self::ALIAS[strtolower(trim($application))] ?? null;
    }
}

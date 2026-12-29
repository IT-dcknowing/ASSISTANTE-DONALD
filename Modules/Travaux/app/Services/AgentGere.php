<?php

namespace Modules\Travaux\Services;

use Anthropic\Beta\Agents\BetaManagedAgentsAgentToolset20260401Params;
use Anthropic\Beta\Agents\BetaManagedAgentsAgentToolsetDefaultConfigParams;
use Anthropic\Beta\Agents\BetaManagedAgentsAnthropicSkillParams;
use Anthropic\Beta\Agents\BetaManagedAgentsAutoPolicy;
use Anthropic\Beta\Agents\BetaManagedAgentsCustomToolParams;
use Anthropic\Beta\Agents\BetaManagedAgentsModelConfigParams;
use Anthropic\Beta\Agents\BetaManagedAgentsWebFetchToolConfigParams;
use Anthropic\Beta\Agents\BetaManagedAgentsWebSearchToolConfigParams;
use Anthropic\Beta\BetaMonetaryAmount;
use Anthropic\Beta\Environments\BetaCloudConfigParams;
use Anthropic\Beta\Environments\BetaLimitedNetworkParams;
use Anthropic\Beta\Environments\BetaPackagesParams;
use Anthropic\Beta\Environments\BetaUnrestrictedNetwork;
use Anthropic\Beta\Sessions\BetaManagedAgentsBudgetLimit;
use Anthropic\Beta\Sessions\BetaManagedAgentsFileResourceParams;
use Anthropic\Beta\Sessions\Events\ManagedAgentsUserCustomToolResultEventParams;
use Anthropic\Beta\Sessions\Events\ManagedAgentsUserInterruptEventParams;
use Anthropic\Beta\Sessions\Events\ManagedAgentsUserMessageEventParams;
use Anthropic\Beta\Sessions\Events\ManagedAgentsUserToolConfirmationEventParams;
use Anthropic\Client;
use Anthropic\Core\FileParam;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Models\Setting;
use Modules\Travaux\Contracts\MoteurAgent;
use RuntimeException;
use Throwable;

/**
 * Travaux longs avec Claude Managed Agents : l'agent (prompt, outils,
 * compétences) et ses environnements sont créés une fois, puis réutilisés ;
 * chaque travail ouvre une session. Une modification des réglages ou des
 * outils crée une nouvelle version de l'agent (jamais d'archivage).
 */
class AgentGere implements MoteurAgent
{
    private const BETA = 'managed-agents-2026-04-01';

    /**
     * @param  array{cle_api: ?string, modele: string}  $config
     */
    public function __construct(private array $config, private ConsignesAgent $consignes, private ReglagesAgent $reglages, private ?Client $client = null) {}

    public function estDisponible(): bool
    {
        return filled($this->config['cle_api']) && $this->reglages->actif();
    }

    public function deposer(string $contenu, string $nom, string $mime): string
    {
        return $this->client()->files->upload(file: FileParam::fromString($contenu, $nom, $mime))->id;
    }

    public function demarrer(string $titre, string $consigne, array $fichiers, bool $rechercheWeb, ?int $budgetCentimes): string
    {
        $agent = $this->agent($rechercheWeb);

        $ressources = [];
        foreach ($fichiers as $identifiant => $nom) {
            $ressources[] = BetaManagedAgentsFileResourceParams::with(fileID: $identifiant, mountPath: '/'.$nom);
        }

        $session = $this->client()->beta->sessions->create(
            agent: ['type' => 'agent', 'id' => $agent['id'], 'version' => $agent['version']],
            environmentID: $this->environnement($rechercheWeb),
            budget: $budgetCentimes === null ? null : BetaManagedAgentsBudgetLimit::with(maxListCost: BetaMonetaryAmount::with(amount: (string) $budgetCentimes, currency: 'USD')),
            resources: $ressources === [] ? null : $ressources,
            title: mb_substr($titre, 0, 200),
        );

        $this->client()->beta->sessions->events->send($session->id, events: [
            ManagedAgentsUserMessageEventParams::with(content: [['type' => 'text', 'text' => $consigne]]),
        ]);

        return $session->id;
    }

    public function evenements(string $session, ?string $depuis): array
    {
        $page = $this->client()->beta->sessions->events->list(
            $session,
            createdAtGte: $depuis === null ? null : new DateTimeImmutable($depuis),
            limit: 1000,
            order: 'asc',
        );

        $evenements = [];
        foreach ($page->pagingEachItem() as $evenement) {
            $evenements[] = self::normaliser($evenement);
        }

        return $evenements;
    }

    public function repondreOutil(string $session, string $evenement, array $resultat, bool $erreur): void
    {
        $texte = json_encode($resultat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';

        $this->client()->beta->sessions->events->send($session, events: [
            ManagedAgentsUserCustomToolResultEventParams::with(customToolUseID: $evenement, content: [['type' => 'text', 'text' => $texte]], isError: $erreur),
        ]);
    }

    public function refuserOutil(string $session, string $evenement, string $motif): void
    {
        $this->client()->beta->sessions->events->send($session, events: [
            ManagedAgentsUserToolConfirmationEventParams::with(result: 'deny', toolUseID: $evenement, denyMessage: $motif),
        ]);
    }

    public function interrompre(string $session): void
    {
        $this->client()->beta->sessions->events->send($session, events: [ManagedAgentsUserInterruptEventParams::with()]);
    }

    public function oublier(string $session, array $fichiers): void
    {
        // Une session au travail ne se supprime pas : elle est d'abord arrêtée.
        rescue(fn () => $this->interrompre($session), report: false);
        foreach (array_unique([...$fichiers, ...array_column($this->fichiersProduits($session), 'id')]) as $fichier) {
            $this->client()->files->delete($fichier);
        }
        $this->client()->beta->sessions->delete($session);
    }

    public function fichiersProduits(string $session): array
    {
        $fichiers = [];
        foreach ($this->client()->beta->files->list(scopeID: $session, limit: 100, betas: [self::BETA])->pagingEachItem() as $fichier) {
            $fichiers[] = ['id' => $fichier->id, 'nom' => $fichier->filename, 'mime' => $fichier->mimeType, 'taille' => $fichier->sizeBytes];
        }

        return $fichiers;
    }

    public function telecharger(string $fichier): string
    {
        return $this->client()->files->download($fichier);
    }

    public function cout(string $session): ?int
    {
        $montant = $this->client()->beta->sessions->retrieve($session)->usage->listCost?->amount;

        return $montant === null ? null : (int) $montant;
    }

    private function client(): Client
    {
        if (! filled($this->config['cle_api'])) {
            throw new RuntimeException('Clé API Claude absente.');
        }

        return $this->client ??= new Client(apiKey: $this->config['cle_api']);
    }

    /**
     * Agent à jour (version) pour le mode demandé ; créé ou mis à jour si
     * le prompt, les outils, le modèle ou les réglages ont changé.
     *
     * @return array{id: string, version: int}
     */
    private function agent(bool $rechercheWeb): array
    {
        $outils = $this->consignes->outils();
        $systeme = $this->consignes->systeme();
        $competences = array_values((array) config('travaux.agent.competences', []));
        $modele = BetaManagedAgentsModelConfigParams::with(id: $this->config['modele'], effort: $this->reglages->effort());
        $signature = md5((string) json_encode([$systeme, $outils, $competences, $this->config['modele'], $this->reglages->effort(), $rechercheWeb]));
        $cle = 'travaux.agent.'.($rechercheWeb ? 'web' : 'local');

        $enregistre = Setting::lire($cle);
        if (is_array($enregistre) && ($enregistre['signature'] ?? null) === $signature) {
            return ['id' => $enregistre['id'], 'version' => (int) $enregistre['version']];
        }

        return Cache::lock('travaux-preparation-agent', 120)->block(60, function () use ($cle, $signature, $enregistre, $outils, $systeme, $competences, $modele, $rechercheWeb): array {
            $parametres = [
                'model' => $modele,
                'system' => $systeme,
                'tools' => [
                    BetaManagedAgentsAgentToolset20260401Params::with(
                        defaultConfig: BetaManagedAgentsAgentToolsetDefaultConfigParams::with(enabled: true, permissionPolicy: BetaManagedAgentsAutoPolicy::with()),
                        configs: [
                            BetaManagedAgentsWebFetchToolConfigParams::with(enabled: $rechercheWeb),
                            BetaManagedAgentsWebSearchToolConfigParams::with(enabled: $rechercheWeb),
                        ],
                    ),
                    ...array_map(fn (array $outil): BetaManagedAgentsCustomToolParams => BetaManagedAgentsCustomToolParams::with(
                        description: $outil['description'],
                        inputSchema: $outil['inputSchema'] + ['type' => 'object'],
                        name: $outil['name'],
                    ), $outils),
                ],
                'skills' => array_map(fn (string $competence): BetaManagedAgentsAnthropicSkillParams => BetaManagedAgentsAnthropicSkillParams::with(skillID: $competence), $competences),
            ];

            $agents = $this->client()->beta->agents;
            if (is_array($enregistre) && filled($enregistre['id'] ?? null)) {
                $actuel = $agents->retrieve($enregistre['id']);
                $agent = $agents->update($enregistre['id'], ...$parametres + ['version' => $actuel->version]);
            } else {
                $agent = $agents->create(...$parametres + ['name' => 'Donalde – travaux'.($rechercheWeb ? ' (web)' : '')]);
            }

            Setting::ecrire($cle, ['id' => $agent->id, 'version' => $agent->version, 'signature' => $signature]);

            return ['id' => $agent->id, 'version' => (int) $agent->version];
        });
    }

    /**
     * Environnement du bac à sable : réseau fermé (paquets Python seulement)
     * sans recherche web ; ouvert quand la recherche web est activée, car les
     * outils web suivent les règles réseau de l'environnement.
     */
    private function environnement(bool $rechercheWeb): string
    {
        $paquets = array_values((array) config('travaux.agent.paquets_python', []));
        $signature = md5((string) json_encode([$paquets, $rechercheWeb]));
        $cle = 'travaux.environnement.'.($rechercheWeb ? 'web' : 'local');

        $enregistre = Setting::lire($cle);
        if (is_array($enregistre) && ($enregistre['signature'] ?? null) === $signature) {
            return $enregistre['id'];
        }

        return Cache::lock('travaux-preparation-environnement', 120)->block(60, function () use ($cle, $signature, $paquets, $rechercheWeb): string {
            $environnement = $this->client()->beta->environments->create(
                name: 'donald-travaux-'.($rechercheWeb ? 'web' : 'local').'-'.substr($signature, 0, 8),
                config: BetaCloudConfigParams::with(
                    networking: $rechercheWeb ? BetaUnrestrictedNetwork::with() : BetaLimitedNetworkParams::with(allowPackageManagers: true),
                    packages: $paquets === [] ? null : BetaPackagesParams::with(pip: $paquets),
                ),
            );

            Setting::ecrire($cle, ['id' => $environnement->id, 'signature' => $signature]);

            return $environnement->id;
        });
    }

    /**
     * @return array{id: string, type: string, date: string, texte?: string, nom?: string, entree?: array<string, mixed>, arret?: string, permission?: ?string, erreur?: string}
     */
    private static function normaliser(object $evenement): array
    {
        $type = (string) self::champ($evenement, 'type');
        $traite = self::champ($evenement, 'processedAt');
        $date = $traite instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($traite)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP')
            : now('UTC')->format('Y-m-d\TH:i:s.uP');

        $resultat = ['id' => (string) self::champ($evenement, 'id'), 'type' => $type, 'date' => $date];

        switch ($type) {
            case 'agent.message':
                $resultat['texte'] = collect((array) self::champ($evenement, 'content'))
                    ->map(fn (mixed $bloc): string => is_object($bloc) && self::champ($bloc, 'type') === 'text' ? (string) self::champ($bloc, 'text') : '')
                    ->implode('');
                break;
            case 'agent.tool_use':
            case 'agent.custom_tool_use':
            case 'agent.mcp_tool_use':
                $resultat['nom'] = (string) self::champ($evenement, 'name');
                $resultat['entree'] = (array) self::champ($evenement, 'input');
                $resultat['permission'] = $type === 'agent.custom_tool_use' ? null : self::champ($evenement, 'evaluatedPermission');
                break;
            case 'session.status_idle':
                $arret = self::champ($evenement, 'stopReason');
                $resultat['arret'] = is_object($arret) ? (string) self::champ($arret, 'type') : 'end_turn';
                break;
            case 'session.error':
                $erreur = self::champ($evenement, 'error');
                $resultat['erreur'] = is_object($erreur) ? (string) self::champ($erreur, 'message') : 'Erreur inconnue';
                break;
        }

        return $resultat;
    }

    /**
     * Lecture prudente d'un champ d'objet du SDK (absent selon le type d'événement).
     */
    private static function champ(object $objet, string $propriete): mixed
    {
        try {
            return $objet->{$propriete} ?? null;
        } catch (Throwable) {
            return null;
        }
    }
}

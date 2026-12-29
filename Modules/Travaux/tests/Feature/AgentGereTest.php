<?php

namespace Modules\Travaux\Tests\Feature;

use Anthropic\Client;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Setting;
use Modules\Travaux\Services\AgentGere;
use Modules\Travaux\Services\ConsignesAgent;
use Modules\Travaux\Services\ReglagesAgent;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Vérifie, sans réseau, ce que le SDK envoie réellement à l'API Managed Agents.
 */
class AgentGereTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{methode: string, chemin: string, requete: string, beta: string, corps: mixed}> */
    public array $requetes = [];

    private function agent(): AgentGere
    {
        $test = $this;
        $transport = new class($test) implements ClientInterface
        {
            public function __construct(private AgentGereTest $test) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $corps = (string) $request->getBody();
                $this->test->requetes[] = [
                    'methode' => $request->getMethod(),
                    'chemin' => $request->getUri()->getPath(),
                    'requete' => $request->getUri()->getQuery(),
                    'beta' => $request->getHeaderLine('anthropic-beta'),
                    'corps' => json_decode($corps, true) ?? $corps,
                ];

                return AgentGereTest::reponse($request->getMethod(), $request->getUri()->getPath());
            }
        };

        $client = new Client(apiKey: 'cle-de-test', requestOptions: ['transporter' => $transport, 'maxRetries' => 0]);

        return new AgentGere(['cle_api' => 'cle-de-test', 'modele' => 'claude-opus-5-5'], $this->app->make(ConsignesAgent::class), new ReglagesAgent, $client);
    }

    public static function reponse(string $methode, string $chemin): ResponseInterface
    {
        $json = fn (array $donnees): Response => new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($donnees));
        $maintenant = '2026-12-07T10:00:00Z';

        return match (true) {
            $chemin === '/v1/agents' => $json(['type' => 'agent', 'id' => 'agent_1', 'version' => 1, 'name' => 'Donalde', 'created_at' => $maintenant, 'updated_at' => $maintenant]),
            $chemin === '/v1/environments' => $json(['type' => 'environment', 'id' => 'env_1', 'name' => 'donald', 'created_at' => $maintenant, 'updated_at' => $maintenant]),
            $chemin === '/v1/sessions' => $json(['type' => 'session', 'id' => 'sesn_1', 'status' => 'idle', 'created_at' => $maintenant, 'updated_at' => $maintenant]),
            $chemin === '/v1/sessions/sesn_1' => $json(['type' => 'session', 'id' => 'sesn_1', 'status' => 'idle', 'created_at' => $maintenant, 'updated_at' => $maintenant, 'usage' => ['list_cost' => ['amount' => '842', 'currency' => 'USD']]]),
            $chemin === '/v1/sessions/sesn_1/events' && $methode === 'GET' => $json(['data' => [
                ['type' => 'agent.message', 'id' => 'sevt_1', 'processed_at' => '2026-12-07T10:00:01Z', 'content' => [['type' => 'text', 'text' => 'Bonjour'], ['type' => 'text', 'text' => ' Constant']]],
                ['type' => 'agent.custom_tool_use', 'id' => 'sevt_2', 'processed_at' => '2026-12-07T10:00:02Z', 'name' => 'creer_tache', 'input' => ['titre' => 'Relancer']],
                ['type' => 'agent.tool_use', 'id' => 'sevt_3', 'processed_at' => '2026-12-07T10:00:03Z', 'name' => 'bash', 'input' => ['command' => 'ls'], 'evaluated_permission' => 'ask'],
                ['type' => 'session.status_idle', 'id' => 'sevt_4', 'processed_at' => '2026-12-07T10:00:04Z', 'stop_reason' => ['type' => 'requires_action', 'event_ids' => ['sevt_2']]],
            ], 'next_page' => null]),
            str_starts_with($chemin, '/v1/sessions/sesn_1/events') => $json(['data' => []]),
            $chemin === '/v1/files' && $methode === 'POST' => $json(['type' => 'file', 'id' => 'file_entree', 'filename' => 'a.csv', 'mime_type' => 'text/csv', 'size_bytes' => 3, 'created_at' => $maintenant]),
            $chemin === '/v1/files' => $json(['data' => [['type' => 'file', 'id' => 'file_sortie', 'filename' => 'Rapport.docx', 'mime_type' => 'application/octet-stream', 'size_bytes' => 5, 'created_at' => $maintenant]], 'has_more' => false]),
            $chemin === '/v1/files/file_sortie/content' => new Response(200, ['Content-Type' => 'application/octet-stream'], 'DOCX!'),
            default => new Response(404, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"not_found_error","message":"inconnu"}}'),
        };
    }

    /**
     * @return array{methode: string, chemin: string, requete: string, beta: string, corps: mixed}
     */
    private function requete(string $methode, string $chemin): array
    {
        foreach ($this->requetes as $requete) {
            if ($requete['methode'] === $methode && $requete['chemin'] === $chemin) {
                return $requete;
            }
        }
        $this->fail("Requête {$methode} {$chemin} absente.");
    }

    public function test_le_demarrage_cree_agent_environnement_et_session(): void
    {
        config(['travaux.agent.effort' => 'high', 'travaux.agent.competences' => ['docx', 'xlsx']]);
        $agent = $this->agent();

        $fichier = $agent->deposer('a;b', 'a.csv', 'text/csv');
        $session = $agent->demarrer('Analyse', 'Consigne détaillée', [$fichier => 'a.csv'], false, 2500);

        $this->assertSame('file_entree', $fichier);
        $this->assertSame('sesn_1', $session);

        $creation = $this->requete('POST', '/v1/agents')['corps'];
        $this->assertSame(['id' => 'claude-opus-5-5', 'effort' => 'high'], $creation['model']);
        $this->assertSame([['type' => 'anthropic', 'skill_id' => 'docx'], ['type' => 'anthropic', 'skill_id' => 'xlsx']], $creation['skills']);
        $boite = $creation['tools'][0];
        $this->assertSame('agent_toolset_20260401', $boite['type']);
        $this->assertSame(['type' => 'auto'], $boite['default_config']['permission_policy']);
        $this->assertSame([['name' => 'web_fetch', 'enabled' => false], ['name' => 'web_search', 'enabled' => false]], array_map(fn (array $c): array => array_intersect_key($c, array_flip(['name', 'enabled'])), $boite['configs']));
        $outils = array_column(array_slice($creation['tools'], 1), 'name');
        $this->assertContains('creer_tache', $outils);
        $this->assertSame([], preg_grep('/^(supprimer|envoyer)_/', $outils));
        $this->assertSame('custom', $creation['tools'][1]['type']);
        $this->assertArrayHasKey('input_schema', $creation['tools'][1]);

        $environnement = $this->requete('POST', '/v1/environments')['corps'];
        $this->assertSame('limited', $environnement['config']['networking']['type']);
        $this->assertTrue($environnement['config']['networking']['allow_package_managers']);
        $this->assertContains('python-docx', $environnement['config']['packages']['pip']);

        $ouverture = $this->requete('POST', '/v1/sessions');
        $this->assertStringContainsString('managed-agents-2026-04-01', $ouverture['beta']);
        $this->assertSame(['type' => 'agent', 'id' => 'agent_1', 'version' => 1], $ouverture['corps']['agent']);
        $this->assertSame('env_1', $ouverture['corps']['environment_id']);
        $this->assertSame(['type' => 'limit', 'max_list_cost' => ['amount' => '2500', 'currency' => 'USD']], $ouverture['corps']['budget']);
        $this->assertSame([['type' => 'file', 'file_id' => 'file_entree', 'mount_path' => '/a.csv']], $ouverture['corps']['resources']);

        $message = $this->requete('POST', '/v1/sessions/sesn_1/events')['corps']['events'][0];
        $this->assertSame(['type' => 'user.message', 'content' => [['type' => 'text', 'text' => 'Consigne détaillée']]], $message);

        // Deuxième travail : l'agent et l'environnement enregistrés sont réutilisés.
        $this->requetes = [];
        $agent->demarrer('Autre', 'Autre consigne', [], false, null);
        $this->assertSame(['/v1/sessions', '/v1/sessions/sesn_1/events'], array_column($this->requetes, 'chemin'));
        $this->assertSame('agent_1', Setting::lire('travaux.agent.local')['id']);
    }

    public function test_la_recherche_web_ouvre_le_reseau_et_active_les_outils_web(): void
    {
        $this->agent()->demarrer('Veille', 'Consigne', [], true, null);

        $creation = $this->requete('POST', '/v1/agents')['corps'];
        $this->assertSame([true, true], array_column($creation['tools'][0]['configs'], 'enabled'));
        $this->assertSame('unrestricted', $this->requete('POST', '/v1/environments')['corps']['config']['networking']['type']);
        $this->assertArrayNotHasKey('budget', $this->requete('POST', '/v1/sessions')['corps']);
    }

    public function test_les_evenements_sont_lus_et_les_reponses_envoyees(): void
    {
        $agent = $this->agent();

        $evenements = $agent->evenements('sesn_1', '2026-12-07T10:00:00.000000+00:00');

        $this->assertSame('Bonjour Constant', $evenements[0]['texte']);
        $this->assertSame('2026-12-07T10:00:01.000000+00:00', $evenements[0]['date']);
        $this->assertSame(['titre' => 'Relancer'], $evenements[1]['entree']);
        $this->assertSame('ask', $evenements[2]['permission']);
        $this->assertSame('requires_action', $evenements[3]['arret']);
        $this->assertStringContainsString('created_at', urldecode($this->requete('GET', '/v1/sessions/sesn_1/events')['requete']));

        $agent->repondreOutil('sesn_1', 'sevt_2', ['ok' => true, 'resume' => 'Tâche créée'], false);
        $agent->refuserOutil('sesn_1', 'sevt_3', 'Non validé');
        $agent->interrompre('sesn_1');

        $envois = array_values(array_filter($this->requetes, fn (array $r): bool => $r['methode'] === 'POST'));
        $this->assertSame(['type' => 'user.custom_tool_result', 'custom_tool_use_id' => 'sevt_2', 'content' => [['type' => 'text', 'text' => '{"ok":true,"resume":"Tâche créée"}']], 'is_error' => false], $envois[0]['corps']['events'][0]);
        $this->assertSame(['type' => 'user.tool_confirmation', 'result' => 'deny', 'tool_use_id' => 'sevt_3', 'deny_message' => 'Non validé'], $envois[1]['corps']['events'][0]);
        $this->assertSame('user.interrupt', $envois[2]['corps']['events'][0]['type']);
    }

    public function test_les_fichiers_produits_et_le_cout_sont_recuperes(): void
    {
        $agent = $this->agent();

        $this->assertSame([['id' => 'file_sortie', 'nom' => 'Rapport.docx', 'mime' => 'application/octet-stream', 'taille' => 5]], $agent->fichiersProduits('sesn_1'));
        $liste = $this->requete('GET', '/v1/files');
        $this->assertStringContainsString('scope_id=sesn_1', $liste['requete']);
        $this->assertStringContainsString('managed-agents-2026-04-01', $liste['beta']);

        $this->assertSame('DOCX!', $agent->telecharger('file_sortie'));
        $this->assertSame(842, $agent->cout('sesn_1'));
    }
}

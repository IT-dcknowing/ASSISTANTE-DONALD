<?php

namespace Modules\Integrations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\LiaisonFlowImpossible;
use Modules\Integrations\Services\TaskFlowHttp;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASKFLOW joint par son dossier. Le programme PHP est remplacé par un script qui
 * note ce qu'il reçoit : le vrai pont demande une vraie installation de TASKFLOW.
 */
class PontFlowTest extends TestCase
{
    use RefreshDatabase;

    private string $script;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->script = (string) tempnam(sys_get_temp_dir(), 'pont');
        chmod($this->script, 0755);
        config([
            'integrations.applications.taskflow.url' => null,
            'integrations.applications.taskflow.jeton' => null,
            'integrations.ponts.taskflow' => ['dossier' => '/srv/taskflow', 'compte' => 12, 'droits' => 'lire, ecrire', 'php' => $this->script, 'delai' => 20],
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->script);
        @unlink($this->script.'.recu');
        parent::tearDown();
    }

    public function test_la_demande_passe_par_l_entree_standard_sans_les_reglages_de_donalde(): void
    {
        putenv('DB_DATABASE=base_de_donalde');
        $_ENV['CLE_SECRETE'] = 'secret';
        $this->repond(201, ['data' => ['id' => 5, 'title' => 'Signer']]);

        $this->assertInstanceOf(TaskFlowHttp::class, app(TaskFlow::class));
        $this->assertSame(5, app(TaskFlow::class)->creerTache(['title' => '$(id) `x`'])['id']);

        $recu = json_decode((string) file_get_contents($this->script.'.recu'), true);
        $this->assertSame(['/srv/taskflow', 12, ['lire', 'ecrire'], 'POST', '/api/donald/tasks', ['title' => '$(id) `x`']], [
            $recu['demande']['dossier'], $recu['demande']['compte'], $recu['demande']['droits'], $recu['demande']['methode'], $recu['demande']['chemin'], $recu['demande']['donnees'],
        ]);
        $this->assertCount(1, $recu['arguments']);
        $this->assertStringEndsWith('Integrations/taskflow/pont.php', $recu['arguments'][0]);
        $this->assertSame('false', $recu['env']['APP_RUNNING_IN_CONSOLE']);
        $this->assertSame([], array_intersect(['DB_DATABASE', 'DB_CONNECTION', 'APP_KEY', 'APP_ENV', 'CLE_SECRETE'], array_keys($recu['env'])));
        $this->assertSame(1, AuditLog::query()->where('action', 'flow.action')->count());

        unset($_ENV['CLE_SECRETE']);
        putenv('DB_DATABASE=:memory:');
    }

    public function test_un_refus_de_taskflow_reste_un_refus(): void
    {
        $this->repond(403, ['message' => 'Accès refusé.']);

        $this->artisan('donalde:taskflow')->assertFailed()->expectsOutputToContain('TASKFLOW refuse l’accès');
        $this->expectException(RequestException::class);
        app(TaskFlow::class)->employes();
    }

    public static function pannes(): array
    {
        return [
            'dossier' => ['dossier', 'le dossier indiqué'],
            'root' => ['root', 'pas avec root'],
            'droits du dossier' => ['ecriture', 'dossier storage'],
            'démarrage' => ['demarrage', 'n’a pas démarré'],
        ];
    }

    #[DataProvider('pannes')]
    public function test_une_panne_est_expliquee(string $panne, string $attendu): void
    {
        $this->repond(0, null, $panne);

        $this->artisan('donalde:taskflow')->assertFailed()->expectsOutputToContain($attendu);
    }

    public function test_sans_reponse_lisible_rien_n_est_confirme(): void
    {
        file_put_contents($this->script, "#!/bin/sh\necho '{\"code\":200,\"corps\":{}}'\n");

        $this->expectException(LiaisonFlowImpossible::class);
        app(TaskFlow::class)->creerTache(['title' => 'x']);
    }

    public function test_le_vrai_pont_refuse_un_autre_chemin_et_un_faux_dossier(): void
    {
        config(['integrations.ponts.taskflow.php' => null, 'integrations.ponts.taskflow.dossier' => sys_get_temp_dir()]);

        foreach (['/api/clients' => 'n’existe pas', '/api/donald/tasks' => 'le dossier indiqué'] as $chemin => $attendu) {
            try {
                app(ClientFlow::class)->executer('taskflow', 'GET', $chemin);
                $this->fail($chemin);
            } catch (LiaisonFlowImpossible $exception) {
                $this->assertStringContainsString($attendu, $exception->getMessage());
            }
        }
    }

    public function test_le_jeton_installe_passe_avant_le_dossier(): void
    {
        config(['integrations.applications.taskflow.url' => 'https://taskflow.exemple.com', 'integrations.applications.taskflow.jeton' => 'jeton']);
        Http::fake(['taskflow.exemple.com/*' => Http::response(['data' => []])]);

        app(TaskFlow::class)->employes();

        Http::assertSentCount(1);
        $this->assertFileDoesNotExist($this->script.'.recu');
    }

    private function repond(int $code, ?array $corps, ?string $panne = null): void
    {
        $reponse = var_export(json_encode(['code' => $code, 'corps' => $corps, 'panne' => $panne]), true);
        file_put_contents($this->script, '#!'.PHP_BINARY."\n".<<<PHP
        <?php
        \$demande = json_decode(stream_get_contents(STDIN), true);
        file_put_contents(__FILE__.'.recu', json_encode(['demande' => \$demande, 'arguments' => array_slice(\$argv, 1), 'env' => getenv()]));
        echo "bavardage\n".\$demande['marque'].{$reponse}."\n";
        PHP);
    }
}

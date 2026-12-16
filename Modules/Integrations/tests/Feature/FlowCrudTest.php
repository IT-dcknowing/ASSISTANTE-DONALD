<?php

namespace Modules\Integrations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Outils\AgirApplicationFlow;
use Modules\Integrations\Outils\ConsulterTaskFlow;
use Modules\Integrations\Outils\CreerTacheTaskFlow;
use Modules\Integrations\Outils\ModifierTacheTaskFlow;
use Modules\Integrations\Outils\SupprimerTacheTaskFlow;
use Tests\TestCase;

class FlowCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_taskflow_crud_complet_et_blocage_super_admin(): void
    {
        config([
            'integrations.applications.taskflow.url' => 'https://taskflow.dc-knowing.com',
            'integrations.applications.taskflow.jeton' => 'token-taskflow',
            'integrations.applications.cellflow.url' => 'https://selflow.dc-knowing.com',
            'integrations.applications.cellflow.jeton' => 'token-selflow',
        ]);

        Http::fake([
            'https://taskflow.dc-knowing.com/api/tasks*' => Http::sequence()
                ->push(['data' => ['id' => 10, 'title' => 'Déclaration CNPS']], 201)
                ->push(['data' => [['id' => 10, 'title' => 'Déclaration CNPS', 'status' => 'open']]], 200)
                ->push(['data' => ['id' => 10, 'status' => 'done']], 200)
                ->push([], 200),
            'https://selflow.dc-knowing.com/api/invoices*' => Http::response(['data' => [['id' => 1, 'total' => 250000]]], 200),
        ]);

        $cree = app(CreerTacheTaskFlow::class)->executer(['title' => 'Déclaration CNPS']);
        $this->assertTrue($cree['ok']);
        $this->assertSame(10, $cree['tache']['id']);

        $liste = app(ConsulterTaskFlow::class)->executer([]);
        $this->assertTrue($liste['ok']);
        $this->assertCount(1, $liste['taches']);

        $modifie = app(ModifierTacheTaskFlow::class)->executer(['id' => 10, 'status' => 'done']);
        $this->assertTrue($modifie['ok']);

        $supprime = app(SupprimerTacheTaskFlow::class)->executer(['id' => 10]);
        $this->assertTrue($supprime['ok']);

        $selflow = app(AgirApplicationFlow::class)->executer([
            'application' => 'selflow',
            'methode' => 'GET',
            'chemin' => '/api/invoices',
        ]);
        $this->assertTrue($selflow['ok']);

        $interdit = app(AgirApplicationFlow::class)->executer([
            'application' => 'selflow',
            'methode' => 'GET',
            'chemin' => '/api/super-admin/users',
        ]);
        $this->assertFalse($interdit['ok']);
    }
}

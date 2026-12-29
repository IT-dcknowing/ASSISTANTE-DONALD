<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Outils\AgirApplicationFlow;
use Modules\Integrations\Outils\ConsulterTaskFlow;
use Modules\Integrations\Outils\CreerTacheTaskFlow;
use Modules\Integrations\Outils\ModifierTacheTaskFlow;
use Modules\Integrations\Outils\SupprimerTacheTaskFlow;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FlowCrudTest extends TestCase
{
    use RefreshDatabase;

    private int $message = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'integrations.applications.taskflow.url' => 'https://taskflow.exemple.com',
            'integrations.applications.taskflow.jeton' => 'token-taskflow',
            'integrations.applications.cellflow.url' => 'https://selflow.exemple.com',
            'integrations.applications.cellflow.jeton' => 'token-selflow',
        ]);
        Http::preventStrayRequests();
    }

    public function test_lire_creer_et_modifier_sans_confirmation(): void
    {
        $this->ecrit('Crée la tâche Déclaration CNPS, puis marque-la terminée');
        Http::fake([
            'https://taskflow.exemple.com/api/donald/tasks*' => Http::sequence()
                ->push(['data' => ['id' => 10, 'title' => 'Déclaration CNPS']], 201)
                ->push(['data' => [['id' => 10, 'title' => 'Déclaration CNPS', 'status' => 'open']]])
                ->push(['data' => ['id' => 10, 'status' => 'done']]),
            'https://selflow.exemple.com/api/invoices*' => Http::response(['data' => [['id' => 1]]]),
        ]);

        $this->assertSame(10, app(CreerTacheTaskFlow::class)->executer(['title' => 'Déclaration CNPS'])['tache']['id']);
        $this->assertCount(1, app(ConsulterTaskFlow::class)->executer([])['taches']);
        $this->assertTrue(app(ModifierTacheTaskFlow::class)->executer(['id' => 10, 'status' => 'done'])['ok']);

        $this->assertTrue($this->agir('GET', '/api/invoices?page=2')['ok']);
        $this->ecrit('Crée la facture');
        $this->assertTrue($this->agir('POST', '/api/invoices', ['total' => 5000])['ok']);
    }

    public function test_une_suppression_montre_puis_attend_le_oui(): void
    {
        Http::fake(['https://selflow.exemple.com/api/clients/12' => Http::response(['data' => ['id' => 12, 'name' => 'SARL Ivoire']])]);

        $this->ecrit('Supprime le client 12 dans Selflow');
        $demande = $this->agir('DELETE', '/api/clients/12');
        $this->assertTrue($demande['a_valider']);
        $this->assertStringContainsString('SARL Ivoire', $demande['resume']);
        // Le modèle ne peut pas se confirmer lui-même dans le même message.
        $this->agir('DELETE', '/api/clients/12');
        $this->assertSame(0, $this->suppressions());

        $this->ecrit('Oui, supprime');
        $this->assertTrue($this->agir('DELETE', '/api/clients/12')['ok']);
        $this->assertSame(1, $this->suppressions());

        // L'accord ne sert qu'une fois, et pour cette seule fiche.
        $this->assertFalse($this->agir('DELETE', '/api/clients/12')['ok']);
        $this->assertSame(1, $this->suppressions());
    }

    public function test_un_accord_ne_vaut_ni_pour_une_autre_fiche_ni_apres_un_refus(): void
    {
        Http::fake(['https://selflow.exemple.com/*' => Http::response(['data' => ['name' => 'X']])]);

        $this->ecrit('Supprime le client 12');
        $this->agir('DELETE', '/api/clients/12');
        $this->ecrit('Oui');
        $this->assertFalse($this->agir('DELETE', '/api/clients/13')['ok']);

        $this->ecrit('Non, garde-le');
        $this->assertFalse($this->agir('DELETE', '/api/clients/13')['ok']);
        $this->assertSame(0, $this->suppressions());
    }

    public function test_une_action_destructive_deguisee_demande_aussi_l_accord(): void
    {
        Http::fake();
        $this->ecrit('Fais le ménage');

        $this->assertTrue($this->agir('POST', '/api/clients/12/delete')['a_valider']);
        $this->assertTrue($this->agir('POST', '/api/clients/bulkDelete', ['ids' => [1, 2]])['a_valider']);
        $this->assertTrue($this->agir('PATCH', '/api/clients/12', ['deleted_at' => '2026-01-01'])['a_valider']);
        Http::assertNothingSent();
    }

    public function test_supprimer_une_tache_taskflow_en_deux_temps(): void
    {
        Http::fake(['https://taskflow.exemple.com/api/donald/tasks/10' => Http::response(['data' => ['id' => 10, 'title' => 'Déclaration CNPS']])]);
        $outil = app(SupprimerTacheTaskFlow::class);

        $this->ecrit('Supprime la tâche 10');
        $this->assertStringContainsString('Déclaration CNPS', $outil->executer(['id' => 10])['resume']);
        $this->ecrit('ok');
        $this->assertTrue($outil->executer(['id' => 10])['ok']);
        $this->assertSame(1, $this->suppressions());
    }

    public function test_hors_discussion_ou_pour_un_collaborateur_rien_n_est_supprime(): void
    {
        Http::fake();

        $this->assertFalse($this->agir('POST', '/api/clients', ['nom' => 'X'])['ok']);
        $this->assertFalse($this->agir('DELETE', '/api/clients/12')['ok']);
        $this->assertFalse(app(SupprimerTacheTaskFlow::class)->executer(['id' => 10])['ok']);
        $this->assertFalse(app(CreerTacheTaskFlow::class)->executer(['title' => 'X'])['ok']);
        $this->assertFalse(app(ModifierTacheTaskFlow::class)->executer(['id' => 10, 'status' => 'done'])['ok']);

        $this->ecrit('Supprime le client 12', Role::Collaborateur);
        $this->assertFalse($this->agir('POST', '/api/clients', ['nom' => 'X'])['ok']);
        $this->assertFalse($this->agir('DELETE', '/api/clients/12')['ok']);
        $this->assertFalse(app(CreerTacheTaskFlow::class)->executer(['title' => 'X'])['ok']);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>}>
     */
    public static function appelsRefuses(): array
    {
        return [
            'super admin' => ['GET', '/api/super-admin/users', []],
            'administration' => ['GET', '/api/admin/users', []],
            'jetons' => ['POST', '/api/tokens', []],
            'remontée de dossier' => ['GET', '/api/../admin', []],
            'caractère encodé' => ['GET', '/api/%61dmin', []],
            'adresse complète' => ['GET', 'https://ailleurs.test/api/x', []],
            'autre hôte' => ['GET', '//ailleurs.test/api', []],
            'hors API' => ['GET', '/clients', []],
            'suppression en masse' => ['DELETE', '/api/clients', []],
            'suppression avec liste' => ['DELETE', '/api/clients/12', ['ids' => [1, 2]]],
            'méthode déguisée' => ['POST', '/api/clients/12', ['_method' => 'DELETE']],
            'suppression en lecture' => ['GET', '/api/clients/12/delete', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    #[DataProvider('appelsRefuses')]
    public function test_les_chemins_dangereux_sont_refuses(string $methode, string $chemin, array $donnees): void
    {
        Http::fake();
        $this->ecrit('oui');

        $resultat = $this->agir($methode, $chemin, $donnees);

        $this->assertFalse($resultat['ok']);
        $this->assertArrayNotHasKey('a_valider', $resultat);
        Http::assertNothingSent();
    }

    public function test_une_redirection_ou_une_adresse_sans_https_echoue(): void
    {
        Http::fake(['https://selflow.exemple.com/*' => Http::response('', 302, ['Location' => 'https://ailleurs.test'])]);
        $this->assertFalse($this->agir('GET', '/api/clients')['ok']);
        Http::assertSentCount(1);

        config(['integrations.applications.cellflow.url' => 'http://selflow.exemple.com']);
        $this->assertFalse($this->agir('GET', '/api/clients')['ok']);
        Http::assertSentCount(1);
    }

    private function ecrit(string $texte, Role $role = Role::Proprietaire): void
    {
        $precedent = $this->message ?: null;
        $this->message++;
        app(ContexteOutils::class)->definir(1, $this->message, User::factory()->create(['role' => $role, 'actif' => true]), $texte, $precedent);
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function agir(string $methode, string $chemin, array $donnees = []): array
    {
        return app(AgirApplicationFlow::class)->executer(['application' => 'selflow', 'methode' => $methode, 'chemin' => $chemin, 'donnees' => $donnees]);
    }

    private function suppressions(): int
    {
        return Http::recorded(fn ($requete): bool => $requete->method() === 'DELETE')->count();
    }
}

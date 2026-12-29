<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Outils\AgirApplicationFlow;
use Modules\Integrations\Outils\ConsulterTaskFlow;
use Modules\Integrations\Outils\CreerTacheTaskFlow;
use Modules\Integrations\Outils\ModifierTacheTaskFlow;
use Modules\Integrations\Outils\SupprimerTacheTaskFlow;
use Modules\Integrations\Services\BaseFlow;
use Modules\Integrations\Services\LiaisonFlowImpossible;
use Modules\Integrations\Services\SuiviEquipe;
use Modules\Integrations\Services\TaskFlowBase;
use Modules\Integrations\Services\TaskFlowHttp;
use Modules\Integrations\Veille\EquipeASuivre;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La base de TASKFLOW est imitée par un fichier SQLite qui a ses tables et colonnes lues.
 */
class TaskFlowBaseTest extends TestCase
{
    use RefreshDatabase;

    private string $fichier;

    private User $constant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 10:00:00');
        Http::preventStrayRequests();
        $this->fichier = (string) tempnam(sys_get_temp_dir(), 'taskflow');
        $this->remplir(new PDO("sqlite:{$this->fichier}"));
        config([
            'integrations.applications.taskflow.url' => null,
            'integrations.applications.taskflow.jeton' => null,
            'integrations.bases.taskflow' => ['compte' => 12, 'connexion' => ['driver' => 'sqlite', 'database' => $this->fichier, 'password' => 'secret-de-la-base']],
        ]);
        $this->constant = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('flow_taskflow');
        unlink($this->fichier);
        parent::tearDown();
    }

    public function test_seules_les_taches_visibles_de_la_societe_sont_lues(): void
    {
        $taskFlow = app(TaskFlow::class);
        $this->assertInstanceOf(TaskFlowBase::class, $taskFlow);

        // Ni privée (3), ni à la corbeille (4), ni d'une autre société (5) ; la terminée (2) selon la période.
        $this->assertSame([1, 6, 7], array_column($taskFlow->tachesOuvertes(), 'id'));
        ['taches' => $taches, 'complet' => $complet] = $taskFlow->tachesDeLaPeriode('2026-12-07', '2026-12-13');
        $this->assertTrue($complet);
        $this->assertSame([1, 2, 6, 7], array_column($taches, 'id'));
        $this->assertSame([1, 6, 7], array_column($taskFlow->tachesDeLaPeriode('2026-11-01', '2026-11-07')['taches'], 'id'));

        $parId = array_column($taches, null, 'id');
        $this->assertSame(['open', 'done', 'review', 'in_progress'], array_column($parId, 'statut'));
        $this->assertSame('SARL Exemple', $parId[1]['client']);
        $this->assertSame('2026-12-01', $parId[1]['echeance']);
        $this->assertSame([['id' => 13, 'nom' => 'Awa Kouassi']], $parId[1]['responsables']);
        // Sans assigné, la personne responsable.
        $this->assertSame([['id' => 12, 'nom' => 'Constant Keyman']], $parId[6]['responsables']);

        $this->assertSame([7], array_column($taskFlow->tachesOuvertes('Fait'), 'id'));
    }

    public function test_les_employes_sont_ceux_de_la_societe_sans_les_clients(): void
    {
        $employes = array_column(app(TaskFlow::class)->employes(), null, 'id');

        $this->assertSame([14, 13, 12], array_keys($employes));
        $this->assertSame(['Compta', true, false], [$employes[13]['service'], $employes[13]['actif'], $employes[13]['soi']]);
        $this->assertTrue($employes[12]['soi']);
        $this->assertFalse($employes[14]['actif']);
    }

    public function test_l_ecran_equipe_marche_sans_bouton_de_relance(): void
    {
        $this->artisan('donalde:equipe')->assertSuccessful();

        $this->actingAs($this->constant)->get(route('integrations.equipe'))->assertOk()
            ->assertSee('Bilan en retard')
            ->assertSee('relance à copier')
            ->assertDontSee(route('integrations.equipe.relancer', 13));
        $this->post(route('integrations.equipe.relancer', 13))->assertSessionHas('alerte', TaskFlow::MESSAGE_LECTURE_SEULE);

        $point = collect(app(EquipeASuivre::class)->points())->first(fn ($p): bool => str_starts_with($p->cle, 'equipe:13:'));
        $this->assertNotNull($point);
        $this->assertSame([], $point->actions);
        $this->assertFalse(app(SuiviEquipe::class)->peutRelancer());
    }

    public function test_un_ordre_d_ecriture_est_refuse_clairement(): void
    {
        app(ContexteOutils::class)->definir(1, 1, $this->constant, 'Crée une tâche dans TaskFlow, puis supprime la tâche 1');

        foreach ([
            [CreerTacheTaskFlow::class, ['title' => 'Nouvelle', 'responsables' => ['Awa']]],
            [ModifierTacheTaskFlow::class, ['id' => 1, 'status' => 'done']],
            [SupprimerTacheTaskFlow::class, ['id' => 1]],
            [AgirApplicationFlow::class, ['application' => 'taskflow', 'methode' => 'POST', 'chemin' => '/api/donald/tasks']],
        ] as [$outil, $parametres]) {
            $this->assertSame(['ok' => false, 'resume' => TaskFlow::MESSAGE_LECTURE_SEULE], app($outil)->executer($parametres), $outil);
        }
        $this->assertTrue(app(ConsulterTaskFlow::class)->executer([])['ok']);
    }

    public function test_toute_requete_autre_qu_une_lecture_est_refusee(): void
    {
        foreach ([
            fn (Connection $b) => $b->table('tasks')->where('id', 1)->update(['heading' => 'x']),
            fn (Connection $b) => $b->table('tasks')->delete(),
            fn (Connection $b) => $b->statement('drop table tasks'),
            fn (Connection $b) => $b->unprepared('/* select */ delete from tasks'),
        ] as $essai) {
            try {
                app(BaseFlow::class)->lire('taskflow', $essai);
                $this->fail('Écriture acceptée');
            } catch (LiaisonFlowImpossible $exception) {
                $this->assertStringContainsString('lecture seule', $exception->getMessage());
            }
        }
        $this->assertCount(3, app(TaskFlow::class)->tachesOuvertes());
    }

    public static function comptesRefuses(): array
    {
        return ['client' => [15], 'désactivé' => [14], 'sans société' => [99], 'inconnu' => [500]];
    }

    #[DataProvider('comptesRefuses')]
    public function test_un_compte_inadapte_ne_lit_rien(int $compte): void
    {
        config(['integrations.bases.taskflow.compte' => $compte]);

        $this->artisan('donalde:taskflow')->assertFailed()->expectsOutputToContain("le compte numéro {$compte} est absent");
        $this->expectException(LiaisonFlowImpossible::class);
        app(TaskFlow::class)->tachesOuvertes();
    }

    public function test_le_controle_dit_ce_qu_il_voit_sans_secret(): void
    {
        $this->artisan('donalde:taskflow')->assertSuccessful()
            ->expectsOutputToContain('Compte relié : Constant Keyman.')
            ->expectsOutputToContain('Employés actifs : 2. Tâches ouvertes : 3.')
            ->doesntExpectOutputToContain('secret-de-la-base');

        config(['integrations.bases.taskflow.compte' => 0]);
        $this->artisan('donalde:taskflow')->assertFailed()->expectsOutputToContain('TASKFLOW_COMPTE_ID');
    }

    public function test_une_table_absente_donne_une_raison_lisible(): void
    {
        (new PDO("sqlite:{$this->fichier}"))->exec('drop table tasks');

        $this->artisan('donalde:equipe')->assertFailed();
        $this->assertStringNotContainsString('select', (string) app(SuiviEquipe::class)->panne()['raison']);
    }

    public function test_l_acces_installe_passe_avant_la_base(): void
    {
        config(['integrations.applications.taskflow.url' => 'https://taskflow.exemple.com', 'integrations.applications.taskflow.jeton' => 'jeton']);

        $this->assertInstanceOf(TaskFlowHttp::class, app(TaskFlow::class));
    }

    public function test_la_notice_donne_exactement_les_droits_utiles(): void
    {
        preg_match_all('/^GRANT SELECT \((.+)\) ON `BASE_TASKFLOW`\.`(\w+)` /m', (string) file_get_contents(base_path('docs/TASKFLOW-LECTURE-DIRECTE.md')), $m);

        $this->assertSame(TaskFlowBase::COLONNES, array_combine($m[2], array_map(fn (string $c): array => explode(', ', $c), $m[1])));
        $this->assertStringNotContainsString('password', implode($m[1]));
    }

    private function remplir(PDO $base): void
    {
        // Seulement les colonnes déclarées : en lire une autre ferait échouer le test.
        foreach (TaskFlowBase::COLONNES as $table => $colonnes) {
            $base->exec("create table {$table} (".implode(' numeric, ', $colonnes).' numeric)');
        }
        $lignes = [
            'roles' => [[1, 'admin'], [2, 'employee'], [3, 'client']],
            'users' => [[12, 1, 'Constant Keyman', 'c@exemple.test', 'active'], [13, 1, 'Awa Kouassi', 'a@exemple.test', 'active'], [14, 1, 'Ancien Parti', null, 'deactive'], [15, 1, 'Client Un', null, 'active'], [20, 2, 'Autre Société', null, 'active'], [99, null, 'Plateforme', null, 'active']],
            'role_user' => [[12, 1], [13, 2], [14, 2], [15, 3], [20, 2], [99, 1]],
            'employee_details' => [[13, 1], [14, 1], [20, 1]],
            'teams' => [[1, 'Compta']],
            'taskboard_columns' => [[11, 1, 'À faire', 'incomplete'], [12, 1, 'Terminé', 'completed'], [13, 1, 'À valider', 'waiting_approval'], [14, 1, 'Chez le client', 'chez-le-client']],
            'projects' => [[1, 'Fiscalité', 15]],
            'client_details' => [[15, 'SARL Exemple']],
            'tasks' => [
                [1, 1, 'Bilan en retard', 'high', '2026-11-20', '2026-12-01 00:00:00', null, '2026-11-20 08:00:00', null, 0, 1, 11, null],
                [2, 1, 'Terminée', 'low', null, '2026-12-08', '2026-12-08 09:00:00', null, null, 0, null, 12, null],
                [3, 1, 'Privée', 'low', null, '2026-12-08', null, null, null, 1, null, 11, null],
                [4, 1, 'Corbeille', 'low', null, '2026-12-08', null, null, '2026-12-02', 0, null, 11, null],
                [5, 2, 'Autre société', 'low', null, '2026-12-08', null, null, null, 0, null, 11, null],
                [6, 1, 'À relire', 'low', null, '2026-12-20', null, null, null, 0, null, 13, 12],
                [7, 1, 'Fait à 100%', 'low', null, null, null, null, null, 0, null, 14, null],
            ],
            'task_users' => [[1, 13], [5, 20]],
        ];
        foreach ($lignes as $table => $valeurs) {
            foreach ($valeurs as $ligne) {
                $base->prepare("insert into {$table} values (".implode(', ', array_fill(0, count($ligne), '?')).')')->execute($ligne);
            }
        }
    }
}

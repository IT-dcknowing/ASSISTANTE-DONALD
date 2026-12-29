<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Models\TacheTaskFlow;
use Modules\Integrations\Outils\ModifierTacheTaskFlow;
use Modules\Integrations\Veille\TachesTaskFlowASuivre;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Taches\Outils\CreerTache;
use Modules\Taches\Outils\MettreAJourTache;
use Modules\Taches\Outils\RestaurerTache;
use Modules\Taches\Outils\SupprimerTache;
use Tests\TestCase;

class TachesDesDeuxCotesTest extends TestCase
{
    use RefreshDatabase;

    private User $constant;

    /** @var array<int, array<string, mixed>> Tâches du faux TASKFLOW */
    private array $laBas = [];

    private int $prochain = 100;

    /** Panne : « avant » n'enregistre rien, « apres » enregistre puis coupe la réponse. */
    private ?string $panne = null;

    private int $refus = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 10:00:00');
        $this->constant = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        Http::preventStrayRequests();
        Http::fake(fn (Request $r) => $this->repondre($r));
        $this->relier();
    }

    public function test_une_tache_du_cabinet_est_creee_modifiee_et_supprimee_des_deux_cotes(): void
    {
        $this->ecrit('Confie la déclaration TVA à Awa pour le 15 janvier');
        $reponse = app(CreerTache::class)->executer(['titre' => 'Déclaration TVA', 'pole' => 'cabinet', 'priorite' => 1, 'echeance' => '2027-01-15T09:00:00', 'description' => 'Avec les annexes', 'responsables' => ['Awa']]);

        $this->assertSame('Aussi dans TaskFlow, confiée à Awa Kouassi.', $reponse['taskflow']);
        $this->assertSame(['title' => 'Déclaration TVA', 'status' => 'open', 'priority' => 'high', 'due_date' => '2027-01-15', 'description' => 'Avec les annexes', 'assignee_ids' => [13]], collect($this->laBas[100])->except('id', 'created_at')->all());

        $this->ecrit('Repousse-la au 20 et confie-la à Yao');
        $reponse = app(MettreAJourTache::class)->executer(['id' => $reponse['id'], 'reporter_a' => '2027-01-20T09:00:00', 'responsables' => ['Yao Koffi']]);
        $this->assertStringContainsString('confiée à Yao Koffi', $reponse['resume']);
        $this->assertSame(['2027-01-20', [14]], [$this->laBas[100]['due_date'], $this->laBas[100]['assignee_ids']]);

        $tache = Tache::query()->sole();
        $this->ecrit('Supprime la tâche Déclaration TVA');
        $this->assertStringContainsString('Retirée aussi de TaskFlow', app(SupprimerTache::class)->executer(['ids' => [$tache->id]])['resume']);
        $this->assertSame([], $this->laBas);

        // Récupérée : elle revient aussi dans TASKFLOW, à la même personne.
        $this->ecrit('Remets-la');
        app(RestaurerTache::class)->executer(['id' => $tache->id]);
        $this->assertSame([[14]], array_column($this->laBas, 'assignee_ids'));
    }

    public function test_les_gestes_a_l_ecran_partent_dans_la_minute_une_seule_fois(): void
    {
        $this->actingAs($this->constant)->post(route('taches.store'), ['titre' => 'Relire le bilan', 'pole' => 'cabinet', 'priorite' => 3])->assertSessionHasNoErrors();
        $this->assertSame([], $this->laBas);

        $this->artisan('donalde:taches-taskflow')->assertSuccessful();
        $this->artisan('donalde:taches-taskflow')->assertSuccessful();
        $this->assertCount(1, $this->laBas);
        // Sans nom donné, elle est à Constant.
        $this->assertSame([12], $this->laBas[100]['assignee_ids']);

        $tache = Tache::query()->sole();
        foreach (['taches.show', 'taches.edit'] as $page) {
            $this->get(route($page, $tache))->assertSee('Aussi dans TaskFlow, confiée à Constant Keyman.')->assertSee('https://tacheflux.exemple.test/account/tasks/100');
        }
        $this->post(route('taches.basculer', $tache));
        $this->artisan('donalde:taches-taskflow');
        $this->assertSame('done', $this->laBas[100]['status']);
        $this->delete(route('taches.destroy', $tache));
        $this->artisan('donalde:taches-taskflow');
        $this->assertSame([], $this->laBas);
    }

    public function test_le_prive_reste_dans_donalde_sauf_demande_expresse(): void
    {
        $this->ecrit('Rappelle-moi le rendez-vous chez le médecin');
        $reponse = app(CreerTache::class)->executer(['titre' => 'Médecin', 'pole' => 'sante', 'taskflow' => true]);
        $this->assertStringContainsString('Dans Donalde seulement', $reponse['taskflow']);
        $this->assertStringNotContainsString('TaskFlow', $reponse['resume']);

        $this->ecrit('Achète le cadeau, mets-le aussi dans TaskFlow');
        $this->assertStringContainsString('Aussi dans TaskFlow', app(CreerTache::class)->executer(['titre' => 'Cadeau', 'pole' => 'famille', 'taskflow' => true])['resume']);

        $this->ecrit('Ajoute « négocier le bail », garde-la pour moi');
        $bail = app(CreerTache::class)->executer(['titre' => 'Bail', 'pole' => 'cabinet', 'taskflow' => false]);
        app(MettreAJourTache::class)->executer(['id' => $bail['id'], 'priorite' => 1]);
        $this->artisan('donalde:taches-taskflow');
        $this->assertSame(['Cadeau'], array_column($this->laBas, 'title'));

        // Une tâche du cabinet reclassée dans le privé quitte TASKFLOW.
        $this->ecrit('Ajoute appeler Koné');
        $id = app(CreerTache::class)->executer(['titre' => 'Appeler Koné', 'pole' => 'cabinet'])['id'];
        $this->assertCount(2, $this->laBas);
        $this->ecrit('En fait c’est pour la famille');
        app(MettreAJourTache::class)->executer(['id' => $id, 'pole' => 'famille']);
        $this->assertCount(1, $this->laBas);
    }

    public function test_sans_liaison_la_tache_attend_puis_part_sans_doublon(): void
    {
        config(['integrations.applications.taskflow.jeton' => null]);
        $this->ecrit('Confie l’audit à Awa');
        $reponse = app(CreerTache::class)->executer(['titre' => 'Audit', 'pole' => 'cabinet', 'responsables' => ['Awa']]);
        $this->assertStringContainsString('configuration pas terminée', $reponse['resume']);
        $this->assertStringContainsString('confiée à Awa', $reponse['resume']);
        $this->artisan('donalde:taches-taskflow')->expectsOutputToContain('configuration pas terminée')->assertSuccessful();
        Http::assertNothingSent();

        $this->relier();
        $this->travel(5)->minutes();
        $this->artisan('donalde:taches-taskflow');
        $this->artisan('donalde:taches-taskflow');
        $this->assertCount(1, $this->laBas);
        $this->assertSame([13], $this->laBas[100]['assignee_ids']);
    }

    public function test_une_coupure_apres_la_creation_ne_fait_pas_de_doublon(): void
    {
        $this->panne = 'apres';
        $this->ecrit('Ajoute relancer SOTRA');
        $this->assertStringContainsString('ne répond pas', app(CreerTache::class)->executer(['titre' => 'Relancer SOTRA', 'pole' => 'cabinet'])['resume']);
        $this->assertCount(1, $this->laBas);

        $this->panne = null;
        $this->travel(5)->minutes();
        $this->artisan('donalde:taches-taskflow');
        $this->assertCount(1, $this->laBas);
        $this->assertSame([TacheTaskFlow::LIEE, 100], [TacheTaskFlow::query()->sole()->etat, TacheTaskFlow::query()->sole()->taskflow_id]);
    }

    public function test_un_nom_ambigu_ne_cree_rien_et_un_nom_inconnu_en_attente_est_signale(): void
    {
        $this->ecrit('Confie-la à Koffi');
        $reponse = app(CreerTache::class)->executer(['titre' => 'X', 'pole' => 'cabinet', 'responsables' => ['Koffi']]);
        $this->assertFalse($reponse['ok']);
        $this->assertSame(['Yao Koffi', 'Aka Koffi'], $reponse['collaborateurs']);
        $this->assertDatabaseCount('taches', 0);

        config(['integrations.applications.taskflow.jeton' => null]);
        $id = app(CreerTache::class)->executer(['titre' => 'Audit', 'pole' => 'cabinet', 'responsables' => ['Koffi']])['id'];
        $this->relier();
        $this->travel(5)->minutes();
        $this->artisan('donalde:taches-taskflow');
        $this->assertSame([], $this->laBas);
        $point = collect(app(TachesTaskFlowASuivre::class)->points())->sole();
        $this->assertStringContainsString('plusieurs collaborateurs', $point->detail);

        app(MettreAJourTache::class)->executer(['id' => $id, 'responsables' => ['Aka Koffi']]);
        $this->assertSame([15], $this->laBas[100]['assignee_ids']);
        $this->assertCount(0, collect(app(TachesTaskFlowASuivre::class)->points()));
    }

    public function test_un_changement_fait_dans_taskflow_revient_dans_donalde(): void
    {
        $this->ecrit('Ajoute le bilan');
        $id = app(CreerTache::class)->executer(['titre' => 'Bilan', 'pole' => 'cabinet', 'priorite' => 1, 'echeance' => '2027-01-10T15:30:00'])['id'];
        app(ContexteOutils::class)->effacer();

        $this->laBas[100] = ['due_date' => '2027-01-12', 'status' => 'in_progress', 'assignee_ids' => [14]] + $this->laBas[100];
        $this->artisan('donalde:taches-taskflow', ['--maintenant' => true])->expectsOutputToContain('1 tâche(s) mise(s) à jour');
        $tache = Tache::query()->findOrFail($id);
        $this->assertSame(['2027-01-12 15:30', StatutTache::EnCours, 1], [$tache->echeance_at->format('Y-m-d H:i'), $tache->statut, $tache->priorite->value]);
        $this->assertSame('Yao Koffi', TacheTaskFlow::query()->sole()->responsables[0]['nom']);

        // Rien ne repart : la valeur venait de là-bas.
        Http::assertNotSent(fn (Request $r): bool => $r->method() === 'PUT');

        // Un changement de chaque côté : les deux sont gardés.
        $this->laBas[100]['priority'] = 'low';
        $this->actingAs($this->constant)->put(route('taches.update', $tache), ['titre' => 'Bilan 2026', 'pole' => 'cabinet', 'priorite' => 1]);
        $this->artisan('donalde:taches-taskflow');
        $this->assertSame(['Bilan 2026', 'low'], [$this->laBas[100]['title'], $this->laBas[100]['priority']]);
        $this->assertSame(['Bilan 2026', 4], [$tache->refresh()->titre, $tache->priorite->value]);

        $this->laBas[100]['status'] = 'done';
        $this->artisan('donalde:taches-taskflow', ['--maintenant' => true]);
        $this->assertSame(StatutTache::Faite, $tache->refresh()->statut);
    }

    public function test_une_tache_disparue_de_taskflow_demande_une_decision(): void
    {
        $this->ecrit('Ajoute le bilan');
        $id = app(CreerTache::class)->executer(['titre' => 'Bilan', 'pole' => 'cabinet'])['id'];
        $this->laBas = [];
        $this->artisan('donalde:taches-taskflow', ['--maintenant' => true]);
        $this->assertNotNull(Tache::query()->find($id));

        $point = collect(app(TachesTaskFlowASuivre::class)->points())->sole();
        $this->assertTrue(($point->action('renvoyer')->executer)()['ok']);
        $this->travel(5)->minutes();
        $this->artisan('donalde:taches-taskflow');
        $this->assertCount(1, $this->laBas);

        $this->laBas = [];
        $this->artisan('donalde:taches-taskflow', ['--maintenant' => true]);
        (collect(app(TachesTaskFlowASuivre::class)->points())->sole()->action('garder')->executer)();
        $this->assertCount(0, collect(app(TachesTaskFlowASuivre::class)->points()));
    }

    public function test_une_disparition_en_masse_ne_change_rien(): void
    {
        $this->ecrit('Ajoute ces tâches');
        foreach (range(1, 6) as $n) {
            app(CreerTache::class)->executer(['titre' => "Tâche {$n}", 'pole' => 'cabinet']);
        }
        $this->laBas = [];
        $this->artisan('donalde:taches-taskflow', ['--maintenant' => true])->assertFailed();
        $this->assertSame(6, TacheTaskFlow::query()->where('etat', TacheTaskFlow::LIEE)->count());
    }

    public function test_rien_ne_part_sans_geste_du_proprietaire(): void
    {
        // Agent de fond, rituel ou contenu reçu : aucune discussion, personne de connecté.
        app(CreerTache::class)->executer(['titre' => 'Venue d’un mail', 'pole' => 'cabinet']);
        $this->ecrit('Ajoute une tâche dans TaskFlow', Role::Collaborateur);
        app(CreerTache::class)->executer(['titre' => 'D’un collaborateur', 'pole' => 'cabinet', 'taskflow' => true]);
        $this->travel(5)->minutes();
        $this->artisan('donalde:taches-taskflow');

        $this->assertDatabaseCount('taches_taskflow', 0);
        $this->assertSame([], $this->laBas);
    }

    public function test_l_action_d_une_reunion_va_a_celui_qui_l_a_prise(): void
    {
        $this->actingAs($this->constant);
        Tache::query()->create(['titre' => 'Préparer les annexes', 'pole' => 'cabinet', 'source' => 'reunion', 'interlocuteur' => 'Awa Kouassi']);
        Tache::query()->create(['titre' => 'Envoyer les pièces', 'pole' => 'cabinet', 'source' => 'reunion', 'interlocuteur' => 'Mme Client']);
        $this->artisan('donalde:taches-taskflow');

        $this->assertSame([[13], [12]], array_column($this->laBas, 'assignee_ids'));
    }

    public function test_modifier_par_le_numero_taskflow_met_aussi_donalde_a_jour(): void
    {
        $this->ecrit('Ajoute le bilan');
        $id = app(CreerTache::class)->executer(['titre' => 'Bilan', 'pole' => 'cabinet'])['id'];
        $this->ecrit('Termine la tâche 100 dans TaskFlow');
        $this->assertStringContainsString('dans Donalde aussi', app(ModifierTacheTaskFlow::class)->executer(['id' => 100, 'status' => 'done'])['resume']);
        $this->assertSame(StatutTache::Faite, Tache::query()->findOrFail($id)->statut);
    }

    public function test_un_refus_d_acces_garde_la_tache_en_attente(): void
    {
        $this->refus = 403;
        $this->ecrit('Ajoute le bilan');
        app(CreerTache::class)->executer(['titre' => 'Bilan', 'pole' => 'cabinet']);
        $this->assertSame(TacheTaskFlow::A_ENVOYER, TacheTaskFlow::query()->sole()->etat);
        $this->refus = 0;
        $this->travel(5)->minutes();
        $this->artisan('donalde:taches-taskflow');
        $this->assertCount(1, $this->laBas);
    }

    private function relier(): void
    {
        config([
            'integrations.applications.taskflow.url' => 'https://tacheflux.exemple.test',
            'integrations.applications.taskflow.jeton' => 'jeton-fictif',
        ]);
    }

    private function ecrit(string $texte, Role $role = Role::Proprietaire): void
    {
        $auteur = $role === Role::Proprietaire ? $this->constant : User::factory()->create(['role' => $role, 'actif' => true]);
        app(ContexteOutils::class)->definir(1, random_int(1, 999999), $auteur, $texte);
    }

    private function repondre(Request $r): mixed
    {
        if ($this->refus > 0) {
            return Http::response(['message' => 'Accès refusé.'], $this->refus);
        }
        $noms = [12 => 'Constant Keyman', 13 => 'Awa Kouassi', 14 => 'Yao Koffi', 15 => 'Aka Koffi'];
        $chemin = (string) parse_url($r->url(), PHP_URL_PATH);
        if ($chemin === '/api/donald/employees') {
            return Http::response(['data' => collect($noms)->map(fn (string $n, int $id): array => ['id' => $id, 'name' => $n, 'active' => true, 'self' => $id === 12])->values()->all()]);
        }

        $fiche = fn (array $t): array => collect($t)->except('assignee_ids', 'description')->all() + ['assignees' => array_map(fn (int $id): array => ['id' => $id, 'name' => $noms[$id]], $t['assignee_ids'])];
        $id = (int) basename($chemin);

        if ($r->method() === 'GET' && $id === 0) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $filtres);
            $trouvees = array_filter($this->laBas, fn (array $t): bool => ! isset($filtres['q']) || str_contains($t['title'], $filtres['q']));

            return Http::response(['data' => array_values(array_map($fiche, $trouvees))]);
        }
        if ($id > 0 && ! isset($this->laBas[$id])) {
            return Http::response(['message' => 'Introuvable'], 404);
        }

        switch ($r->method()) {
            case 'POST':
                $id = $this->prochain++;
                $this->laBas[$id] = ['id' => $id, 'created_at' => today()->toDateString()] + $r->data() + ['due_date' => null, 'assignee_ids' => []];
                if ($this->panne === 'apres') {
                    throw new ConnectionException('coupure');
                }
                break;
            case 'PUT':
                $this->laBas[$id] = $r->data() + $this->laBas[$id];
                break;
            case 'DELETE':
                unset($this->laBas[$id]);

                return Http::response(['ok' => true]);
        }

        return Http::response(['data' => $fiche($this->laBas[$id])], $r->method() === 'POST' ? 201 : 200);
    }
}

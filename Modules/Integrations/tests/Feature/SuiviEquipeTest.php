<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Enums\Role;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Core\Services\Suivi;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\OrdreProprietaire;
use Modules\Integrations\Models\RapportEquipe;
use Modules\Integrations\Outils\SuivreEquipe;
use Modules\Integrations\Services\SuiviEquipe;
use Modules\Integrations\Veille\EquipeASuivre;
use Modules\Taches\Outils\CreerTache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SuiviEquipeTest extends TestCase
{
    use RefreshDatabase;

    private User $constant;

    /** @var array<string, mixed> Réponses propres à un test, prioritaires */
    private array $reponses = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Mercredi de la semaine du lundi 7 décembre 2026.
        $this->travelTo('2026-12-09 10:00:00');
        config([
            'integrations.applications.taskflow.url' => 'https://taskflow.exemple.com',
            'integrations.applications.taskflow.jeton' => 'jeton-fictif',
            'integrations.applications.gpflow.url' => 'https://gpflow.exemple.com',
            'integrations.applications.gpflow.jeton' => 'jeton-fictif-gp',
        ]);
        Http::preventStrayRequests();
        Http::fake(function (Request $requete) {
            $chemin = (string) parse_url($requete->url(), PHP_URL_PATH);

            return $this->reponses[$chemin] ?? match ($requete->method() === 'GET' ? $chemin : 'ecriture') {
                '/api/donald/tasks' => Http::response($this->taches($requete)),
                '/api/donald/employees' => Http::response(['data' => [
                    ['id' => 1, 'name' => 'Awa Kouassi', 'email' => 'awa@exemple.test', 'department' => 'Fiscal', 'active' => true],
                    ['id' => 2, 'name' => 'Koffi Yao', 'email' => 'koffi@exemple.test', 'department' => 'Social', 'active' => true],
                    ['id' => 3, 'name' => 'Koffi Aka', 'email' => null, 'department' => null, 'active' => true],
                    ['id' => 4, 'name' => 'Ancien Parti', 'email' => null, 'department' => null, 'active' => false],
                ]]),
                '/api/donald/attendance' => Http::response(['data' => [
                    ['name' => 'Kouassi A.', 'email' => 'AWA@exemple.test', 'present_days' => 3, 'late_days' => 2, 'late_minutes' => 35, 'unjustified_absences' => 0, 'days' => [
                        ['date' => '2026-12-07', 'status' => 'present', 'arrival' => '08:20', 'departure' => '17:00', 'late_minutes' => 20],
                    ]],
                    ['name' => 'YAO Koffi', 'email' => 'autre@exemple.test', 'present_days' => 2, 'late_days' => 0, 'unjustified_absences' => 1, 'days' => []],
                    ['name' => 'Vigile Externe', 'email' => null, 'present_days' => 3, 'late_days' => 1, 'late_minutes' => 5, 'days' => []],
                ]]),
                default => Http::response(['data' => ['id' => 99, 'title' => 'Nouvelle tâche']], 201),
            };
        });

        $this->constant = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
    }

    public function test_la_releve_classe_les_taches_et_rattache_les_pointages(): void
    {
        $this->artisan('donalde:equipe')->assertSuccessful();

        $donnees = RapportEquipe::query()->sole()->donnees;
        $this->assertSame(['du' => '2026-12-07', 'au' => '2026-12-13'], ['du' => $donnees['du'], 'au' => $donnees['au']]);
        $this->assertSame([
            'terminees' => 2, 'terminees_en_retard' => 1, 'ouvertes' => 5, 'en_retard' => 2,
            'a_valider' => 1, 'sans_echeance' => 1, 'retards_pointage' => 3, 'absences' => 1,
        ], $donnees['totaux']);

        $employes = collect($donnees['employes'])->keyBy('nom');
        // Le plus en retard d'abord, et l'ancien collaborateur sans activité n'apparaît pas.
        $this->assertSame(['Awa Kouassi', 'Koffi Yao', 'Koffi Aka'], $employes->keys()->all());
        $this->assertSame([10, 11], array_column($employes['Awa Kouassi']['en_retard'], 'id'));
        $this->assertSame([8, 1], array_column($employes['Awa Kouassi']['en_retard'], 'jours_retard'));
        $this->assertSame([12, 13], array_column($employes['Awa Kouassi']['terminees'], 'id'));
        // La tâche partagée figure chez les deux, mais compte une fois dans les totaux.
        $this->assertSame([11], array_column($employes['Koffi Yao']['en_retard'], 'id'));
        $this->assertSame([14], array_column($employes['Koffi Yao']['a_valider'], 'id'));
        $this->assertSame([16], array_column($donnees['sans_responsable'], 'id'));

        // Par e-mail pour Awa, par nom inversé pour Koffi Yao ; l'inconnu est signalé.
        $this->assertSame(2, $employes['Awa Kouassi']['presence']['retards']);
        $this->assertSame(1, $employes['Koffi Yao']['presence']['absences']);
        $this->assertNull($employes['Koffi Aka']['presence']);
        $this->assertSame(['Vigile Externe'], $donnees['pointages']['non_rapproches']);
    }

    public function test_les_donnees_sont_chiffrees_en_base_et_les_descriptions_ne_sont_pas_gardees(): void
    {
        $this->artisan('donalde:equipe');

        $brut = (string) DB::table('rapports_equipe')->value('donnees');
        $this->assertStringNotContainsString('Kouassi', $brut);
        $clair = (string) json_encode(RapportEquipe::query()->sole()->donnees);
        $this->assertStringNotContainsString('Note confidentielle', $clair);
        $this->assertStringNotContainsString('@exemple.test', $clair);
    }

    public function test_toutes_les_pages_sont_lues(): void
    {
        config(['integrations.applications.gpflow.jeton' => null]);

        $this->artisan('donalde:equipe')->assertSuccessful();

        $pages = Http::recorded(fn (Request $r): bool => str_contains($r->url(), '/api/donald/tasks'))->map(fn (array $paire): string => (string) $paire[0]['page']);
        $this->assertSame(['1', '2'], $pages->values()->all());
        $this->assertSame('non_connecte', RapportEquipe::query()->sole()->donnees['pointages']['etat']);
    }

    public function test_le_rapport_part_une_seule_fois_le_vendredi_soir_au_seul_proprietaire(): void
    {
        Notification::fake();
        $collaborateur = User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]);

        $this->travelTo('2026-12-11 17:35:00');
        $this->artisan('donalde:equipe');
        Notification::assertNothingSent();

        $this->travelTo('2026-12-11 18:35:00');
        $this->artisan('donalde:equipe');
        $this->travelTo('2026-12-12 09:35:00');
        $this->artisan('donalde:equipe');

        Notification::assertSentToTimes($this->constant, RappelAutonomeNotification::class, 1);
        Notification::assertNotSentTo($collaborateur, RappelAutonomeNotification::class);
        Notification::assertSentTo($this->constant, function (RappelAutonomeNotification $n): bool {
            return str_contains($n->message, '2 tâche(s) terminée(s)') && ! str_contains($n->message, 'Awa')
                && str_contains((string) $n->lien, 'semaine=2026-12-07');
        });
    }

    public function test_une_panne_garde_la_derniere_photo_et_le_rapport_part_apres_le_retour(): void
    {
        Notification::fake();
        $this->artisan('donalde:equipe')->assertSuccessful();

        $this->travelTo('2026-12-11 18:35:00');
        $this->reponses['/api/donald/tasks'] = Http::response(['message' => 'non'], 401);
        $this->artisan('donalde:equipe')->assertFailed();
        $this->assertSame('2026-12-09', RapportEquipe::query()->sole()->releve_le->toDateString());
        $this->assertSame('l’accès est refusé (jeton expiré, ou compte relié inadapté)', app(SuiviEquipe::class)->panne()['raison']);
        $this->assertStringContainsString('interrompu', app(Suivi::class)->points()->pluck('titre')->join('|'));
        Notification::assertNothingSent();

        unset($this->reponses['/api/donald/tasks']);
        $this->travelTo('2026-12-12 09:35:00');
        $this->artisan('donalde:equipe')->assertSuccessful();
        $this->assertNull(app(SuiviEquipe::class)->panne());
        Notification::assertSentToTimes($this->constant, RappelAutonomeNotification::class, 1);
    }

    public function test_les_pointages_en_panne_n_empechent_pas_le_rapport(): void
    {
        $this->reponses['/api/donald/attendance'] = Http::response('', 500);

        $this->artisan('donalde:equipe')->assertSuccessful();

        $this->assertSame('en_panne', RapportEquipe::query()->sole()->donnees['pointages']['etat']);
        $this->actingAs($this->constant)->get(route('integrations.equipe'))->assertOk()->assertSee('Pointages injoignables');
    }

    public function test_la_page_est_reservee_au_proprietaire(): void
    {
        $this->artisan('donalde:equipe');

        $this->actingAs($this->constant)->get(route('integrations.equipe'))
            ->assertOk()->assertSee('Awa Kouassi')->assertSee('8 j de retard')->assertSee('Vigile Externe')->assertSee('Tâches sans responsable');

        foreach ([Role::Collaborateur, Role::SuperAdmin] as $role) {
            $autre = User::factory()->create(['role' => $role, 'actif' => true]);
            $this->assertNotSame(200, $this->actingAs($autre)->get(route('integrations.equipe'))->status());
            $this->assertNotContains($this->actingAs($autre)->post(route('integrations.equipe.relancer', 1))->status(), [200]);
        }
        $this->assertSame(0, $this->messagesEnvoyes());
    }

    public function test_un_titre_piege_est_affiche_comme_du_texte(): void
    {
        $this->reponses['/api/donald/tasks'] = Http::response(['data' => [
            [...$this->tache(5, 'open', [1]), 'title' => '"><img src=x onerror=alert(1)>Bilan', 'due_date' => '2026-12-01'],
        ]]);
        $this->artisan('donalde:equipe');

        $this->actingAs($this->constant)->get(route('integrations.equipe'))->assertOk()->assertDontSee('<img src=x', false)->assertSee('Bilan');
    }

    public function test_relancer_depuis_la_page_une_fois_par_jour(): void
    {
        $this->artisan('donalde:equipe');
        $this->actingAs($this->constant);

        $this->post(route('integrations.equipe.relancer', 1))->assertSessionHas('succes');
        $this->post(route('integrations.equipe.relancer', 1))->assertSessionHas('alerte');
        // Koffi Aka n'a rien en retard : rien ne part.
        $this->post(route('integrations.equipe.relancer', 3))->assertSessionHas('alerte');

        $this->assertSame(1, $this->messagesEnvoyes());
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/api/donald/employees/1/messages') && str_contains((string) $r['message'], 'TVA novembre'));
    }

    public function test_le_compte_relie_n_est_pas_relance_mais_peut_recevoir_une_tache(): void
    {
        $this->reponses['/api/donald/employees'] = Http::response(['data' => [
            ['id' => 1, 'name' => 'Constant Keyman', 'email' => null, 'department' => null, 'active' => true, 'self' => true],
            ['id' => 2, 'name' => 'Koffi Yao', 'email' => null, 'department' => null, 'active' => true, 'self' => false],
        ]]);
        $this->artisan('donalde:equipe');

        $page = $this->actingAs($this->constant)->get(route('integrations.equipe'))->assertOk();
        $page->assertDontSee(route('integrations.equipe.relancer', 1))->assertSee(route('integrations.equipe.relancer', 2));
        $this->post(route('integrations.equipe.relancer', 1))->assertSessionHas('alerte');
        $this->assertSame(0, $this->messagesEnvoyes());

        $point = collect(app(EquipeASuivre::class)->points())->first(fn ($p): bool => str_starts_with($p->cle, 'equipe:1:'));
        $this->assertStringStartsWith('Vous : ', $point->titre);
        $this->assertSame([], $point->actions);

        $this->ecrit('Ajoute-moi une tâche dans TaskFlow : signer le bilan');
        $this->assertTrue(app(CreerTache::class)->executer(['titre' => 'Signer le bilan', 'pole' => 'cabinet', 'responsables' => ['moi']])['ok']);
        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST' && ($r['assignee_ids'] ?? null) === [1]);
    }

    public function test_une_erreur_du_serveur_ne_permet_pas_de_relancer_deux_fois(): void
    {
        $this->artisan('donalde:equipe');
        $this->actingAs($this->constant);

        $this->reponses['/api/donald/employees/1/messages'] = Http::response([], 500);
        $this->post(route('integrations.equipe.relancer', 1))->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'vérifiez dans sa messagerie'));
        $this->post(route('integrations.equipe.relancer', 1))->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'déjà été relancé'));

        $this->reponses['/api/donald/employees/2/messages'] = Http::response([], 422);
        $this->post(route('integrations.equipe.relancer', 2))->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'rien n’est parti'));
        unset($this->reponses['/api/donald/employees/2/messages']);
        $this->post(route('integrations.equipe.relancer', 2))->assertSessionHas('succes');
    }

    public function test_dans_la_discussion_seul_un_ordre_ecrit_relance(): void
    {
        $this->artisan('donalde:equipe');
        $suivi = app(Suivi::class);
        $point = $suivi->points()->first(fn ($p): bool => str_starts_with($p->cle, 'equipe:1:'));
        $this->assertTrue($point->haute);
        // Aucun nom sur l'écran verrouillé.
        $this->assertStringNotContainsString('Awa', (string) $point->discret);

        $this->actingAs($this->constant);
        $this->ecrit('Fais-moi le point sur l’équipe');
        $this->assertFalse($suivi->agir($point->cle, 'relancer')['ok']);
        $this->ecrit('Relance Koffi');
        $this->assertFalse($suivi->agir($point->cle, 'relancer')['ok']);
        $this->assertSame(0, $this->messagesEnvoyes());

        $this->ecrit('Relance Awa');
        $this->assertTrue($suivi->agir($point->cle, 'relancer')['ok']);
        $this->assertSame(1, $this->messagesEnvoyes());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function ordresDeRelance(): array
    {
        return [
            'par le nom' => ['Relance Awa sur ses tâches', true],
            'politesse' => ['Donalde, relance-la', true],
            'toute l’équipe' => ['relance toute l’équipe', true],
            'autre personne' => ['Relance Koffi', false],
            'un client' => ['Relance le client Awalé', false],
            'refus' => ['Ne relance pas Awa', false],
            'question' => ['Relance Awa ?', false],
            'plus tard' => ['Relance Awa demain', false],
        ];
    }

    #[DataProvider('ordresDeRelance')]
    public function test_lecture_de_l_ordre_de_relance(string $texte, bool $attendu): void
    {
        $this->assertSame($attendu, (new OrdreProprietaire($texte))->demandeRelance('Awa Kouassi'));
    }

    public function test_confier_une_tache_par_le_nom(): void
    {
        $outil = app(CreerTache::class);
        $this->ecrit('Confie la déclaration CNPS à Koffi');

        $ambigu = $outil->executer(['titre' => 'Déclaration CNPS', 'pole' => 'cabinet', 'responsables' => ['Koffi']]);
        $this->assertFalse($ambigu['ok']);
        $this->assertSame(['Koffi Yao', 'Koffi Aka'], $ambigu['collaborateurs']);
        $this->assertFalse($outil->executer(['titre' => 'X', 'pole' => 'cabinet', 'responsables' => ['Ancien Parti']])['ok']);

        $this->assertTrue($outil->executer(['titre' => 'Déclaration CNPS', 'pole' => 'cabinet', 'echeance' => '2026-12-15', 'responsables' => ['Koffi Yao']])['ok']);
        // Un seul enregistrement : les deux demandes ambiguës n'ont rien créé.
        $creations = Http::recorded(fn (Request $r): bool => $r->method() === 'POST');
        $this->assertCount(1, $creations);
        $this->assertSame([2], $creations->first()[0]['assignee_ids']);
    }

    public function test_l_outil_de_suivi_repond_pour_l_equipe_ou_une_personne(): void
    {
        $this->artisan('donalde:equipe');
        $outil = app(SuivreEquipe::class);

        $equipe = $outil->executer([]);
        $this->assertSame(2, $equipe['collaborateurs'][0]['en_retard']);
        $this->assertArrayNotHasKey('taches', $equipe['collaborateurs'][0]);
        $this->assertCount(2, $outil->executer(['collaborateur' => 'awa'])['collaborateurs'][0]['taches']['en_retard']);
        $this->assertFalse($outil->executer(['semaine' => '2026-11-02'])['ok']);

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));
        $this->assertFalse($outil->executer([])['ok']);
    }

    public function test_sans_connexion_rien_ne_se_passe(): void
    {
        config(['integrations.applications.taskflow.jeton' => null]);

        $this->artisan('donalde:equipe')->assertSuccessful();
        $this->actingAs($this->constant)->get(route('integrations.equipe'))->assertOk()->assertSee('configuration pas terminée');

        $this->assertDatabaseCount('rapports_equipe', 0);
        Http::assertNothingSent();
    }

    public function test_les_rapports_trop_anciens_sont_effaces(): void
    {
        foreach (['2025-11-03', '2026-11-02'] as $lundi) {
            RapportEquipe::query()->create(['semaine_du' => $lundi, 'donnees' => [], 'releve_le' => now()]);
        }

        $this->artisan('model:prune', ['--model' => [RapportEquipe::class]]);

        $this->assertSame(['2026-11-02'], RapportEquipe::query()->get()->map(fn ($r) => $r->semaine_du->toDateString())->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function taches(Request $requete): array
    {
        $this->assertSame('2026-12-07', $requete['completed_from']);

        $toutes = [
            [...$this->tache(10, 'open', [1]), 'title' => 'TVA novembre', 'due_date' => '2026-12-01', 'description' => 'Note confidentielle'],
            [...$this->tache(11, 'in_progress', [1, 2]), 'due_date' => '2026-12-08 00:00:00'],
            [...$this->tache(12, 'done', [1]), 'due_date' => '2026-12-10', 'completed_on' => '2026-12-07'],
            [...$this->tache(13, 'done', [1]), 'due_date' => '2026-12-04', 'completed_on' => '2026-12-08'],
            [...$this->tache(14, 'review', [2]), 'due_date' => '2026-12-20'],
            [...$this->tache(15, 'open', [3])],
            [...$this->tache(16, 'open', []), 'due_date' => '2026-12-30'],
            [...$this->tache(17, 'done', [4]), 'completed_on' => '2026-11-01'],
        ];

        return ['data' => array_slice($toutes, ((int) $requete['page'] - 1) * 5, 5), 'meta' => ['last_page' => 2]];
    }

    /**
     * @param  list<int>  $responsables
     * @return array<string, mixed>
     */
    private function tache(int $id, string $statut, array $responsables): array
    {
        $noms = [1 => 'Awa Kouassi', 2 => 'Koffi Yao', 3 => 'Koffi Aka', 4 => 'Ancien Parti'];

        return ['id' => $id, 'title' => "Tâche {$id}", 'status' => $statut, 'due_date' => null, 'completed_on' => null,
            'assignees' => array_map(fn (int $r): array => ['id' => $r, 'name' => $noms[$r]], $responsables)];
    }

    private function ecrit(string $texte): void
    {
        app(ContexteOutils::class)->definir(1, random_int(1, 999999), $this->constant, $texte);
    }

    private function messagesEnvoyes(): int
    {
        return Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), '/messages'))->count();
    }
}

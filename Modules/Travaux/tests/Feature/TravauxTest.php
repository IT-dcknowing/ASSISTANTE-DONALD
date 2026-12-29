<?php

namespace Modules\Travaux\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\Role;
use Modules\Core\Models\Mesure;
use Modules\Core\Support\Outils;
use Modules\Taches\Models\Tache;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Jobs\ExecuterTravail;
use Modules\Travaux\Models\FichierTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Services\ConsignesAgent;
use Modules\Travaux\Services\ReglagesAgent;
use RuntimeException;
use Tests\TestCase;

class TravauxTest extends TestCase
{
    use RefreshDatabase;

    private MoteurFactice $moteur;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['travaux.suivi.intervalle' => 0, 'travaux.suivi.passage_secondes' => 5]);
        $this->moteur = new MoteurFactice;
        $this->app->instance(MoteurAgent::class, $this->moteur);
    }

    private function proprietaire(): User
    {
        return User::factory()->create(['role' => Role::Proprietaire]);
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed>
     */
    private static function evenement(string $id, string $type, string $seconde, array $champs = []): array
    {
        return ['id' => $id, 'type' => $type, 'date' => '2026-12-07T10:00:'.$seconde.'.000000+00:00'] + $champs;
    }

    public function test_un_travail_avec_fichiers_est_mene_jusqu_aux_livrables(): void
    {
        $this->moteur->lots = [
            [
                self::evenement('e1', 'agent.message', '01', ['texte' => 'Je commence l’analyse du grand livre.']),
                self::evenement('e2', 'agent.tool_use', '02', ['nom' => 'bash', 'entree' => ['description' => 'Calcul des totaux'], 'permission' => 'allow']),
                self::evenement('e3', 'agent.custom_tool_use', '03', ['nom' => 'creer_tache', 'entree' => ['titre' => 'Relancer SOTRA', 'pole' => 'cabinet']]),
                self::evenement('e4', 'session.status_idle', '03', ['arret' => 'requires_action']),
            ],
            [
                self::evenement('e5', 'agent.message', '09', ['texte' => "## Synthèse\n\nCharges totales : **12 500 000 FCFA**."]),
                self::evenement('e6', 'session.status_idle', '10', ['arret' => 'end_turn']),
            ],
        ];
        $this->moteur->produits = [['id' => 'file_sortie', 'nom' => 'Rapport charges 2026.docx', 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'taille' => 7]];
        $this->moteur->contenus = ['file_sortie' => 'CONTENU'];

        $this->actingAs($this->proprietaire());

        $reponse = $this->post(route('travaux.store'), [
            'consigne' => 'Analyse les charges 2026 du grand livre et prépare un rapport Word.',
            'format' => 'word',
            'fichiers' => [UploadedFile::fake()->createWithContent('grand-livre.csv', "compte;montant\n601;12500000\n")],
        ]);

        $travail = Travail::query()->sole();
        $reponse->assertRedirect(route('travaux.show', $travail));

        $this->assertSame(StatutTravail::Termine, $travail->statut);
        $this->assertSame("## Synthèse\n\nCharges totales : **12 500 000 FCFA**.", $travail->reponse);
        $this->assertSame(1234, $travail->cout_centimes);
        $this->assertSame('sesn_factice', $travail->session_id);

        // Fichier déposé, puis monté dans le bac à sable.
        $this->assertSame(['grand-livre.csv' => "compte;montant\n601;12500000\n"], $this->moteur->deposes);
        $this->assertSame(['file_grand-livre.csv' => 'grand-livre.csv'], $this->moteur->demarrage['fichiers']);
        $this->assertStringContainsString('/mnt/session/uploads/grand-livre.csv', $this->moteur->demarrage['consigne']);
        $this->assertStringContainsString('Format de rendu souhaité : word.', $this->moteur->demarrage['consigne']);
        $this->assertSame(2500, $this->moteur->demarrage['budget']);

        // L'outil de l'application a été exécuté une seule fois malgré la relecture des événements.
        $this->assertSame(1, Tache::query()->where('titre', 'Relancer SOTRA')->count());
        $this->assertCount(1, $this->moteur->reponsesOutils);
        $this->assertSame('e3', $this->moteur->reponsesOutils[0]['evenement']);
        $this->assertFalse($this->moteur->reponsesOutils[0]['erreur']);

        $sortie = $travail->sorties()->sole();
        $this->assertSame('Rapport charges 2026.docx', $sortie->nom);
        $this->get(route('travaux.fichier', [$travail, $sortie]))->assertOk()->assertDownload('Rapport charges 2026.docx');

        $this->get(route('travaux.show', $travail))
            ->assertOk()
            ->assertSee('<h2>Synthèse</h2>', false)
            ->assertSee('Rapport charges 2026.docx');

        $this->assertTrue(Mesure::query()->where('type', 'agent')->where('succes', true)->exists());
        $this->assertContains('Exécute un programme : Calcul des totaux', array_column($travail->journal, 'texte'));
    }

    public function test_les_suppressions_et_les_actions_non_validees_sont_refusees(): void
    {
        $tache = Tache::factory()->create(['titre' => 'À garder']);
        $this->moteur->lots = [[
            self::evenement('e1', 'agent.custom_tool_use', '01', ['nom' => 'supprimer_tache', 'entree' => ['id' => $tache->id]]),
            self::evenement('e2', 'agent.tool_use', '02', ['nom' => 'web_fetch', 'entree' => ['url' => 'https://exemple.test'], 'permission' => 'ask']),
            self::evenement('e3', 'session.status_idle', '03', ['arret' => 'end_turn']),
        ]];

        $travail = Travail::factory()->create();
        ExecuterTravail::dispatch($travail->id);

        $this->assertTrue(Tache::query()->whereKey($tache->id)->exists());
        $this->assertTrue($this->moteur->reponsesOutils[0]['erreur']);
        $this->assertSame(['e2'], array_column($this->moteur->refus, 'evenement'));
        $this->assertSame(StatutTravail::Termine, $travail->fresh()->statut);
    }

    public function test_l_agent_ne_recoit_ni_les_suppressions_ni_le_lancement_de_travaux(): void
    {
        $noms = array_column($this->app->make(ConsignesAgent::class)->outils(), 'name');

        $this->assertContains('creer_tache', $noms);
        $this->assertContains('lire_courriels', $noms);
        $this->assertEmpty(array_filter($noms, fn (string $nom): bool => str_starts_with($nom, 'supprimer_')));
        $this->assertNotContains('lancer_travail', $noms);
        $this->assertStringContainsString('/mnt/session/outputs/', $this->app->make(ConsignesAgent::class)->systeme());
    }

    public function test_le_plafond_de_depense_arrete_le_travail_avec_ses_fichiers(): void
    {
        $this->moteur->lots = [[self::evenement('e1', 'session.status_idle', '01', ['arret' => 'budget_reached'])]];
        $this->moteur->produits = [['id' => 'file_partiel', 'nom' => 'brouillon.xlsx', 'mime' => 'application/octet-stream', 'taille' => 3]];
        $this->moteur->contenus = ['file_partiel' => 'XLS'];

        $travail = Travail::factory()->create();
        ExecuterTravail::dispatch($travail->id);

        $travail->refresh();
        $this->assertSame(StatutTravail::Termine, $travail->statut);
        $this->assertStringContainsString('Plafond de dépense atteint', $travail->erreur);
        $this->assertSame(1, $travail->sorties()->count());
    }

    public function test_un_travail_trop_long_est_interrompu(): void
    {
        $travail = Travail::factory()->enCours()->create(['debut_at' => now()->subMinutes(200)]);

        ExecuterTravail::dispatch($travail->id);

        $this->assertSame(StatutTravail::Echec, $travail->fresh()->statut);
        $this->assertSame(['sesn_test'], $this->moteur->interrompues);
    }

    public function test_les_incidents_repetes_mettent_le_travail_en_echec(): void
    {
        config(['travaux.suivi.incidents_max' => 2]);
        $this->moteur->panne = true;
        $travail = Travail::factory()->create();

        ExecuterTravail::dispatch($travail->id);

        $travail->refresh();
        $this->assertSame(StatutTravail::Echec, $travail->statut);
        $this->assertSame(2, $travail->incidents);
    }

    public function test_sans_moteur_le_travail_n_est_pas_lance(): void
    {
        $this->moteur->disponible = false;
        $this->actingAs($this->proprietaire());

        $this->post(route('travaux.store'), ['consigne' => 'Prépare un rapport complet sur la trésorerie.'])
            ->assertRedirect()
            ->assertSessionHas('alerte');

        $this->assertSame(0, Travail::query()->count());
    }

    public function test_un_fichier_non_autorise_est_refuse(): void
    {
        $this->actingAs($this->proprietaire());

        $this->post(route('travaux.store'), [
            'consigne' => 'Analyse ce programme en détail.',
            'fichiers' => [UploadedFile::fake()->create('script.exe', 10)],
        ])->assertSessionHasErrors('fichiers.0');
    }

    public function test_l_utilisateur_suit_et_annule_un_travail(): void
    {
        $travail = Travail::factory()->enCours()->create();
        $travail->noterEtape('outil', 'Lit un fichier : /mnt/session/uploads/a.csv');
        $travail->save();
        $this->actingAs($this->proprietaire());

        $this->get(route('travaux.index'))->assertOk()->assertSee($travail->titre);
        $this->get(route('travaux.show', $travail))->assertOk()->assertSee('travailSuivi', false);
        $this->getJson(route('travaux.etat', $travail))
            ->assertOk()
            ->assertJsonPath('statut', 'en_cours')
            ->assertJsonPath('fini', false)
            ->assertJsonPath('etapes.0.texte', 'Lit un fichier : /mnt/session/uploads/a.csv');

        $this->post(route('travaux.annuler', $travail))->assertRedirect(route('travaux.show', $travail));

        $this->assertSame(StatutTravail::Annule, $travail->fresh()->statut);
        $this->assertSame(['sesn_test'], $this->moteur->interrompues);
    }

    public function test_un_fichier_d_un_autre_travail_n_est_pas_servi(): void
    {
        $premier = Travail::factory()->termine()->create();
        $second = Travail::factory()->termine()->create();
        Storage::disk('local')->put('travaux/'.$second->id.'/sorties/x.csv', 'a;b');
        $fichier = $second->fichiers()->create(['sens' => FichierTravail::SORTIE, 'nom' => 'x.csv', 'chemin' => 'travaux/'.$second->id.'/sorties/x.csv', 'taille' => 3]);

        $this->actingAs($this->proprietaire());

        $this->get(route('travaux.fichier', [$premier, $fichier]))->assertNotFound();
        $this->get(route('travaux.fichier', [$second, $fichier]))->assertOk();
    }

    public function test_le_super_administrateur_n_accede_pas_aux_travaux(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin]));

        $this->get(route('travaux.index'))->assertRedirect(route('admin.index'));
    }

    public function test_donald_lance_un_travail_depuis_la_discussion(): void
    {
        $this->moteur->lots = [[self::evenement('e1', 'session.status_idle', '01', ['arret' => 'end_turn'])]];

        $resultat = $this->app->make(Outils::class)->get('lancer_travail')->executer(['consigne' => 'Recherche les nouveautés fiscales 2027 en Côte d’Ivoire et fais une note PDF.', 'format' => 'pdf']);

        $travail = Travail::query()->sole();
        $this->assertTrue($resultat['ok']);
        $this->assertSame(route('travaux.show', $travail), $resultat['lien']);
        $this->assertSame('pdf', $travail->format);
    }

    public function test_l_agent_se_regle_depuis_la_console(): void
    {
        $champs = config('administration.catalogue.agent.champs');
        $this->assertArrayHasKey('travaux.agent.actif', $champs);
        $this->assertArrayHasKey('travaux.agent.budget_usd', $champs);

        config(['travaux.agent.actif' => 'non', 'travaux.agent.recherche_web' => 'Oui', 'travaux.agent.budget_usd' => '12,5', 'travaux.agent.duree_max_minutes' => '1']);
        $reglages = new ReglagesAgent;

        $this->assertFalse($reglages->actif());
        $this->assertTrue($reglages->rechercheWeb());
        $this->assertSame(1250, $reglages->budgetCentimes());
        $this->assertSame(5, $reglages->dureeMaxMinutes());

        config(['travaux.agent.budget_usd' => '0']);
        $this->assertNull($reglages->budgetCentimes());
    }
}

/**
 * Agent factice : rejoue des lots d'événements (chaque relevé renvoie tout ce
 * qui a eu lieu depuis le curseur, doublons compris, comme l'API).
 */
class MoteurFactice implements MoteurAgent
{
    public bool $disponible = true;

    public bool $panne = false;

    /** @var list<list<array<string, mixed>>> */
    public array $lots = [];

    private int $releves = 0;

    /** @var array<string, string> */
    public array $deposes = [];

    /** @var array<string, mixed> */
    public array $demarrage = [];

    /** @var list<array{evenement: string, resultat: array<string, mixed>, erreur: bool}> */
    public array $reponsesOutils = [];

    /** @var list<array{evenement: string, motif: string}> */
    public array $refus = [];

    /** @var list<string> */
    public array $interrompues = [];

    /** @var list<array{id: string, nom: string, mime: string, taille: int}> */
    public array $produits = [];

    /** @var array<string, string> */
    public array $contenus = [];

    public function estDisponible(): bool
    {
        return $this->disponible;
    }

    public function deposer(string $contenu, string $nom, string $mime): string
    {
        $this->deposes[$nom] = $contenu;

        return 'file_'.$nom;
    }

    public function demarrer(string $titre, string $consigne, array $fichiers, bool $rechercheWeb, ?int $budgetCentimes): string
    {
        if ($this->panne) {
            throw new RuntimeException('Service injoignable');
        }
        $this->demarrage = compact('titre', 'consigne', 'fichiers', 'rechercheWeb') + ['budget' => $budgetCentimes];

        return 'sesn_factice';
    }

    public function evenements(string $session, ?string $depuis): array
    {
        if ($this->panne) {
            throw new RuntimeException('Service injoignable');
        }

        $this->releves = min($this->releves + 1, count($this->lots));
        $tous = array_merge(...array_slice($this->lots, 0, $this->releves) ?: [[]]);

        return array_values(array_filter($tous, fn (array $e): bool => $depuis === null || $e['date'] >= $depuis));
    }

    public function repondreOutil(string $session, string $evenement, array $resultat, bool $erreur): void
    {
        $this->reponsesOutils[] = compact('evenement', 'resultat', 'erreur');
    }

    public function refuserOutil(string $session, string $evenement, string $motif): void
    {
        $this->refus[] = compact('evenement', 'motif');
    }

    public function oublier(string $session, array $fichiers): void {}

    public function interrompre(string $session): void
    {
        $this->interrompues[] = $session;
    }

    public function fichiersProduits(string $session): array
    {
        return $this->produits;
    }

    public function telecharger(string $fichier): string
    {
        return $this->contenus[$fichier] ?? '';
    }

    public function cout(string $session): ?int
    {
        return 1234;
    }
}

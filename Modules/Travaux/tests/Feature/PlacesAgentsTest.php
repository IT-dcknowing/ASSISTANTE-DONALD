<?php

namespace Modules\Travaux\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Jobs\ExecuterTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Services\AnnulationTravail;
use Modules\Travaux\Services\ReglagesAgent;
use Tests\TestCase;

/**
 * Plusieurs agents en même temps : places, tour d'attente, accès de chaque compte.
 */
class PlacesAgentsTest extends TestCase
{
    use RefreshDatabase;

    private AgentsSimultanes $moteur;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['travaux.suivi.intervalle' => 0, 'travaux.suivi.passage_secondes' => 5]);
        $this->moteur = new AgentsSimultanes;
        $this->app->instance(MoteurAgent::class, $this->moteur);
    }

    public function test_un_seul_processus_fait_avancer_plusieurs_agents_a_tour_de_role(): void
    {
        config(['queue.default' => 'database']);
        $this->moteur->relevesAvantLaFin = 3;
        $travaux = Travail::factory()->count(3)->create();
        $travaux->each(fn (Travail $t) => ExecuterTravail::dispatch($t->id));

        // Trois passages : chacun rend la main au suivant au lieu de garder le processus.
        foreach (range(1, 3) as $passage) {
            $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
        }
        $this->assertSame(3, Travail::query()->where('statut', StatutTravail::EnCours)->count());
        $this->assertSame([1, 1, 1], array_values($this->moteur->releves));

        foreach (range(1, 12) as $passage) {
            $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
        }
        $this->assertSame(3, Travail::query()->where('statut', StatutTravail::Termine)->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_au_dela_des_places_un_travail_attend_puis_part_tout_seul(): void
    {
        config(['travaux.agent.simultanes' => 2]);
        $enCours = Travail::factory()->count(2)->enCours()->create();
        $enAttente = Travail::factory()->create();

        ExecuterTravail::dispatch($enAttente->id);
        $this->assertSame(StatutTravail::EnAttente, $enAttente->fresh()->statut);
        $this->assertSame([], $this->moteur->demarres);

        // Un agent arrêté libère sa place : le suivant démarre sans autre geste.
        $this->app->make(AnnulationTravail::class)->annuler($enCours->first());

        $this->assertSame([$enAttente->titre], $this->moteur->demarres);
        $this->assertSame(StatutTravail::Termine, $enAttente->fresh()->statut);
    }

    public function test_un_travail_n_a_jamais_deux_passages_en_attente(): void
    {
        config(['queue.default' => 'database']);
        $travail = Travail::factory()->create();

        ExecuterTravail::dispatch($travail->id);
        ExecuterTravail::dispatch($travail->id);

        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_le_nombre_d_agents_se_regle_dans_la_console(): void
    {
        $this->assertArrayHasKey('travaux.agent.simultanes', config('administration.catalogue.agent.champs'));

        foreach (['3' => 3, '0' => 1, '500' => 20] as $saisi => $attendu) {
            config(['travaux.agent.simultanes' => (string) $saisi]);
            $this->assertSame($attendu, (new ReglagesAgent)->simultanes());
        }
    }

    public function test_chaque_compte_ne_voit_que_ses_agents(): void
    {
        $collaborateur = User::factory()->create(['role' => Role::Collaborateur]);
        $sien = Travail::factory()->for($collaborateur, 'utilisateur')->enCours()->create(['titre' => 'Le mien']);
        $autre = Travail::factory()->for(User::factory()->create(['role' => Role::Proprietaire]), 'utilisateur')->enCours()->create(['titre' => 'Confidentiel']);

        $this->actingAs($collaborateur);
        $this->get(route('travaux.index'))->assertOk()->assertSee('Le mien')->assertDontSee('Confidentiel');
        $this->get(route('travaux.show', $sien))->assertOk();
        $this->get(route('travaux.show', $autre))->assertNotFound();
        $this->getJson(route('travaux.etat', $autre))->assertNotFound();
        $this->postJson(route('travaux.annuler', $autre))->assertNotFound();
        $this->delete(route('travaux.destroy', $autre))->assertNotFound();
        $this->assertSame(StatutTravail::EnCours, $autre->fresh()->statut);

        $this->app->make(ContexteOutils::class)->definir(1, 1, $collaborateur, 'où en sont mes travaux ?');
        $outil = $this->app->make(Outils::class)->get('suivre_travaux');
        $this->assertSame(['Le mien'], array_column($outil->executer(['action' => 'lister'])['travaux'], 'titre'));
        $this->assertFalse($outil->executer(['action' => 'annuler', 'id' => $autre->id])['ok']);
    }

    public function test_un_agent_se_lance_et_s_arrete_depuis_le_volet_sans_changer_de_page(): void
    {
        Queue::fake();
        $this->actingAs($proprietaire = User::factory()->create(['role' => Role::Proprietaire]));

        $id = $this->postJson(route('travaux.store'), ['consigne' => 'Analyse les charges de décembre'])
            ->assertCreated()->assertJsonPath('ok', true)->json('travail');
        $this->assertSame($proprietaire->id, Travail::query()->find($id)->user_id);
        Queue::assertPushed(ExecuterTravail::class, 1);

        $this->postJson(route('travaux.annuler', $id))->assertOk()->assertJsonPath('ok', true);
        $this->postJson(route('travaux.annuler', $id))->assertOk()->assertJsonPath('ok', false);

        $this->moteur->disponible = false;
        $this->postJson(route('travaux.store'), ['consigne' => 'Analyse les charges de décembre'])->assertStatus(409)->assertJsonPath('ok', false);
    }

    public function test_plusieurs_travaux_lances_dans_la_discussion_ont_chacun_leur_titre(): void
    {
        Queue::fake();
        $auteur = User::factory()->create(['role' => Role::Proprietaire]);
        $this->app->make(ContexteOutils::class)->definir(1, 1, $auteur, 'lance les deux études');
        $outil = $this->app->make(Outils::class)->get('lancer_travail');

        $outil->executer(['titre' => 'Loyers à Abidjan', 'consigne' => 'Étudie les loyers de bureaux à Abidjan.']);
        $outil->executer(['consigne' => 'Compare les logiciels de paie.']);

        $this->assertSame(['Loyers à Abidjan', 'Compare les logiciels de paie.'], Travail::query()->oldest('id')->pluck('titre')->all());
        $this->assertSame([$auteur->id], Travail::query()->distinct()->pluck('user_id')->all());
        Queue::assertPushed(ExecuterTravail::class, 2);
    }
}

/**
 * Une session par travail ; chacune finit après un nombre donné de relevés.
 */
class AgentsSimultanes implements MoteurAgent
{
    public bool $disponible = true;

    public int $relevesAvantLaFin = 1;

    /** @var array<string, int> */
    public array $releves = [];

    /** @var list<string> */
    public array $demarres = [];

    public function estDisponible(): bool
    {
        return $this->disponible;
    }

    public function deposer(string $contenu, string $nom, string $mime): string
    {
        return 'file_'.$nom;
    }

    public function demarrer(string $titre, string $consigne, array $fichiers, bool $rechercheWeb, ?int $budgetCentimes): string
    {
        $this->demarres[] = $titre;

        return 'sesn_'.count($this->demarres);
    }

    public function evenements(string $session, ?string $depuis): array
    {
        $this->releves[$session] = ($this->releves[$session] ?? 0) + 1;

        return $this->releves[$session] < $this->relevesAvantLaFin ? [] : [
            ['id' => $session.'-fin', 'type' => 'session.status_idle', 'date' => '2026-12-29T10:00:01.000000+00:00', 'arret' => 'end_turn'],
        ];
    }

    public function repondreOutil(string $session, string $evenement, array $resultat, bool $erreur): void {}

    public function refuserOutil(string $session, string $evenement, string $motif): void {}

    public function oublier(string $session, array $fichiers): void {}

    public function interrompre(string $session): void {}

    public function fichiersProduits(string $session): array
    {
        return [];
    }

    public function telecharger(string $fichier): string
    {
        return '';
    }

    public function cout(string $session): ?int
    {
        return 10;
    }
}

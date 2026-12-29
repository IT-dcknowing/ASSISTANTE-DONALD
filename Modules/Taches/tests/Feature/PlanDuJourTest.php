<?php

namespace Modules\Taches\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Outils\ListerAgenda;
use Modules\Core\Models\Setting;
use Modules\Core\Services\Alertes;
use Modules\Core\Services\Suivi;
use Modules\Core\Support\Rubriques;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Models\Tache;
use Modules\Taches\Services\PlanDuJour;
use Tests\TestCase;

class PlanDuJourTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-05 06:30', 'Africa/Abidjan'));
    }

    private function tache(string $titre, Priorite $priorite, string $echeance = '2027-01-05 00:00'): Tache
    {
        return Tache::factory()->create(['titre' => $titre, 'priorite' => $priorite, 'echeance_at' => $echeance, 'statut' => 'a_faire']);
    }

    private function rendezVous(string $debut, string $fin): Evenement
    {
        return Evenement::factory()->create(['debut_at' => "2027-01-05 {$debut}", 'fin_at' => "2027-01-05 {$fin}", 'toute_journee' => false]);
    }

    /**
     * @return list<string>
     */
    private function plan(): array
    {
        $this->artisan('donald:planifier')->assertSuccessful();

        return app(PlanDuJour::class)->creneaux()->map(fn (array $c): string => $c['debut']->format('H:i').' '.$c['tache']->titre)->all();
    }

    public function test_les_taches_importantes_sont_placees_dans_les_trous_de_l_agenda(): void
    {
        $this->rendezVous('08:30', '10:00');
        $this->tache('Basse', Priorite::Basse);
        $this->tache('Normale', Priorite::Normale);
        $this->tache('Urgente', Priorite::Urgente);
        $this->tache('Haute', Priorite::Haute);

        $this->assertSame(['10:00 Urgente', '10:45 Haute', '11:30 Normale'], $this->plan());
        $this->assertSame('Votre journée, telle que je l’ai organisée', collect(app(Rubriques::class)->pour('briefing', now()))->firstWhere('cle', 'plan')['titre']);
    }

    public function test_le_plan_se_reorganise_quand_la_journee_change(): void
    {
        $premiere = $this->tache('Première', Priorite::Urgente);
        $this->tache('Deuxième', Priorite::Haute);
        $this->assertSame(['08:00 Première', '08:45 Deuxième'], $this->plan());

        $premiere->marquerFaite();
        $this->rendezVous('08:30', '09:30');
        $this->tache('Avant dix heures trente', Priorite::Normale, '2027-01-05 10:30');

        $this->assertSame(['09:30 Deuxième'], array_slice($this->plan(), 0, 1));
        $this->assertNotContains('Première', app(PlanDuJour::class)->creneaux()->pluck('tache.titre')->all());
    }

    public function test_le_plan_vit_dans_l_agenda_et_respecte_un_creneau_supprime(): void
    {
        $tache = $this->tache('Déclaration TVA', Priorite::Urgente);
        $this->plan();

        $creneau = Evenement::query()->sole();
        $this->assertSame([Evenement::SOURCE_PLAN, $tache->id, '08:45'], [$creneau->source, $creneau->tache_id, $creneau->fin_at->format('H:i')]);
        $this->assertSame($tache->id, app(ListerAgenda::class)->executer(['du' => '2027-01-05'])['evenements'][0]['tache_planifiee']);

        $creneau->update(['debut_at' => '2027-01-05 15:00', 'fin_at' => '2027-01-05 15:45']);
        $this->assertSame(['15:00 Déclaration TVA'], $this->plan());

        $creneau->delete();
        $this->assertSame([], $this->plan());
        $this->assertDatabaseCount('evenements', 0);
    }

    public function test_donald_previent_au_debut_du_creneau_puis_n_insiste_pas(): void
    {
        $proprietaire = User::factory()->create();
        $this->tache('Déclaration TVA', Priorite::Urgente);
        $this->plan();
        $prevu = app(Alertes::class)->aProgrammer();
        $this->assertSame('C’est le moment : Déclaration TVA', $prevu[0]['titre']);
        $this->assertStringNotContainsString('TVA', $prevu[0]['discret']);

        $this->travelTo(Carbon::parse('2027-01-05 08:01', 'Africa/Abidjan'));
        $this->artisan('donald:notifications:verifier');
        $this->artisan('donald:notifications:verifier');

        $donnees = $proprietaire->notifications()->sole()->data;
        $this->assertSame('C’est le moment : Déclaration TVA', $donnees['titre']);
        $this->assertSame($prevu[0]['cle'], $donnees['cle']);

        // « Reporter à demain » depuis l'alerte libère la journée.
        $this->assertTrue(app(Suivi::class)->agir($donnees['cle'], 'demain')['ok']);
        $this->assertSame([], $this->plan());
    }

    public function test_une_tache_qui_a_une_heure_est_rappelee_trente_minutes_avant(): void
    {
        Setting::ecrire('plan.taches_max', '0');
        $proprietaire = User::factory()->create();
        $this->tache('Déposer le dossier', Priorite::Normale, '2027-01-05 11:00');
        $this->tache('Sans heure', Priorite::Normale);
        $this->assertSame([], $this->plan());
        $this->assertSame(['À faire pour 11h00 : Déposer le dossier'], array_column(app(Alertes::class)->aProgrammer(), 'titre'));

        $this->travelTo(Carbon::parse('2027-01-05 10:31', 'Africa/Abidjan'));
        $this->artisan('donald:notifications:verifier');

        $this->assertSame('À faire pour 11h00 : Déposer le dossier', $proprietaire->notifications()->sole()->data['titre']);
    }

    public function test_le_dimanche_et_le_soir_restent_libres(): void
    {
        $this->travelTo(Carbon::parse('2027-01-05 17:40', 'Africa/Abidjan'));
        $this->tache('Tard', Priorite::Urgente);
        $this->assertSame([], $this->plan());

        $this->travelTo(Carbon::parse('2027-01-10 07:00', 'Africa/Abidjan'));
        $this->assertSame([], $this->plan());
    }

    public function test_le_panneau_et_les_pages_s_affichent(): void
    {
        $this->tache('Déclaration TVA', Priorite::Urgente);
        $this->plan();

        $this->actingAs(User::factory()->create())->get(route('core.aujourdhui'))->assertOk()
            ->assertSee('Organisée par Donalde')->assertSee('08h00–08h45')->assertSee('Activer les alertes');
        $this->get(route('core.reglages'))->assertOk()->assertSee('Prévenir avant un rendez-vous');
        $this->get(route('core.notifications'))->assertOk()->assertSee('Alertes sur mes appareils');
    }
}

<?php

namespace Modules\Taches\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Support\Outils;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Tests\TestCase;

class TacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_creer_puis_cocher_une_tache(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('taches.store'), ['titre' => 'Préparer la paie', 'pole' => 'cabinet', 'priorite' => 1])->assertRedirect();
        $tache = Tache::query()->sole();

        $this->post(route('taches.basculer', $tache))->assertRedirect();

        $this->assertSame(StatutTache::Faite, $tache->fresh()->statut);
    }

    public function test_donalde_cree_une_tache_par_son_outil(): void
    {
        app(Outils::class)->get('creer_tache')->executer(['titre' => 'Appeler le pasteur', 'pole' => 'eglise', 'priorite' => 2]);

        $this->assertDatabaseHas('taches', ['titre' => 'Appeler le pasteur', 'pole' => 'eglise']);
    }

    public function test_la_semaine_montre_des_titres_courts_et_compte_le_reste(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->actingAs(User::factory()->create());
        $long = "Vérifier la prise en charge de la panne Selflow par l'équipe informatique";
        Tache::factory()->create(['titre' => $long, 'description' => 'Détail réservé à la fiche', 'echeance_at' => '2026-12-30 08:00:00']);
        foreach (range(1, 5) as $n) {
            Tache::factory()->create(['titre' => "Tâche {$n}", 'echeance_at' => "2026-12-30 1{$n}:00:00"]);
        }
        Tache::factory()->create(['titre' => 'Déjà finie', 'echeance_at' => '2026-12-29 09:00:00', 'statut' => StatutTache::Faite]);

        $this->get(route('taches.index'))->assertOk()
            ->assertSee('Vérifier la prise en charge de la panne Selflow…')->assertDontSee($long)->assertDontSee('Détail réservé')
            ->assertSee('08h00')->assertSee('Tâche 3')->assertDontSee('Tâche 4')->assertSee('+ 2 autres')
            ->assertSee('Déjà finie')->assertSee('1 tâche, dont 1 faite')
            ->assertSee(route('taches.jour', '2026-12-30'));
    }

    public function test_le_jour_resume_chaque_tache_et_la_fiche_dit_tout(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->actingAs(User::factory()->create());
        $tache = Tache::factory()->create(['titre' => 'Préparer le devis', 'description' => 'Reprendre le modèle 2026.', 'interlocuteur' => 'Awa Traoré', 'echeance_at' => '2026-12-30 08:00:00']);
        Tache::factory()->create(['titre' => 'Autre jour', 'echeance_at' => '2026-12-31 08:00:00']);
        Evenement::factory()->create(['titre' => 'RDV banque', 'debut_at' => '2026-12-30 14:00:00', 'fin_at' => '2026-12-30 15:00:00']);

        $this->get(route('taches.jour', '2026-12-30'))->assertOk()
            ->assertSee('Mercredi 30 décembre')->assertSee('Préparer le devis')->assertSee('Reprendre le modèle 2026.')
            ->assertSee('RDV banque')->assertDontSee('Autre jour')->assertSee(route('taches.show', $tache));
        $this->get(route('taches.show', $tache))->assertOk()
            ->assertSee('Reprendre le modèle 2026.')->assertSee('Awa Traoré')->assertSee('Demain 08h00')->assertSee(route('taches.jour', '2026-12-30'));

        $this->get('/taches/jour/nimporte')->assertNotFound();
        $this->get('/taches/jour/2026-99-99')->assertOk();
    }

    public function test_les_retards_et_les_taches_sans_date_s_ouvrent_aussi(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->actingAs(User::factory()->create());
        Tache::factory()->create(['titre' => 'Vieille affaire', 'echeance_at' => '2026-12-20 08:00:00']);
        Tache::factory()->create(['titre' => 'Un jour peut-être', 'echeance_at' => null]);

        $this->get(route('taches.index'))->assertSee('Vieille affaire')->assertSee('Un jour peut-être');
        $this->get(route('taches.jour', 'en-retard'))->assertOk()->assertSee('Vieille affaire')->assertDontSee('Un jour peut-être');
        $this->get(route('taches.jour', 'sans-date'))->assertOk()->assertSee('Un jour peut-être')->assertDontSee('Vieille affaire');
    }

    public function test_depuis_la_fiche_on_reporte_on_modifie_et_on_revient(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->actingAs(User::factory()->create());
        $tache = Tache::factory()->create(['titre' => 'Relancer SOTRA', 'pole' => 'cabinet', 'echeance_at' => '2026-12-20 08:00:00']);
        $fiche = route('taches.show', $tache);

        // En retard : « demain » part d'aujourd'hui, pas de l'ancienne date.
        $this->from($fiche)->post(route('taches.reporter', $tache), ['jours' => 1])->assertRedirect($fiche);
        $this->assertSame('2026-12-30 08:00', $tache->refresh()->echeance_at->format('Y-m-d H:i'));
        $this->from($fiche)->post(route('taches.reporter', $tache), ['jours' => 3])->assertRedirect($fiche);
        $this->assertSame('2027-01-02 08:00', $tache->refresh()->echeance_at->format('Y-m-d H:i'));
        $this->from($fiche)->post(route('taches.reporter', $tache), ['echeance_at' => '2027-01-05T09:00'])->assertRedirect($fiche);
        $this->assertSame('2027-01-05 09:00', $tache->refresh()->echeance_at->format('Y-m-d H:i'));

        $this->put(route('taches.update', $tache), ['titre' => 'Relancer SOTRA', 'pole' => 'cabinet', 'priorite' => 1, 'echeance_at' => '2027-01-05T09:00', 'description' => 'Pièces de novembre'])->assertRedirect($fiche);
        $this->assertSame('Pièces de novembre', $tache->refresh()->description);

        // Retirée depuis sa fiche : la page du jour, pas une page introuvable.
        $this->from($fiche)->delete(route('taches.destroy', $tache))->assertRedirect(route('taches.jour', '2027-01-05'));
        $this->assertSoftDeleted($tache);
    }

    public function test_un_titre_trop_long_devient_court_sans_rien_perdre(): void
    {
        $long = 'Préparer la répétition de la chorale et confirmer la salle avec le responsable, puis envoyer le programme à tout le monde avant samedi';
        app(Outils::class)->get('creer_tache')->executer(['titre' => $long, 'pole' => 'eglise', 'description' => 'Demande du pasteur.']);
        $tache = Tache::query()->sole();

        $this->assertLessThanOrEqual(61, mb_strlen($tache->titre));
        $this->assertStringContainsString($long, $tache->description);
        $this->assertStringContainsString('Demande du pasteur.', $tache->description);
        // Donalde relit tout le détail avant de le compléter.
        $lu = app(Outils::class)->get('lister_taches')->executer(['id' => $tache->id]);
        $this->assertSame($tache->description, $lu['taches'][0]['detail']);
        $this->assertContains('description', app(Outils::class)->get('creer_tache')->schema()['required']);
    }
}

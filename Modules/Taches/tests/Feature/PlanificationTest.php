<?php

namespace Modules\Taches\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Support\Outils;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Taches\Services\PlanDuJour;
use Tests\TestCase;

/**
 * Donalde place des tâches dans l'agenda sur demande et recense ce qui a été fait.
 */
class PlanificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-30 07:00'); // mercredi
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function outil(string $nom, array $parametres = []): array
    {
        return app(Outils::class)->get($nom)->executer($parametres);
    }

    private function rendezVous(string $debut, string $fin, string $titre = 'Rendez-vous'): Evenement
    {
        return Evenement::factory()->create(['titre' => $titre, 'debut_at' => $debut, 'fin_at' => $fin]);
    }

    public function test_les_plages_libres_evitent_les_rendez_vous_et_le_dimanche(): void
    {
        $this->rendezVous('2027-01-02 09:00', '2027-01-02 12:00');
        $this->rendezVous('2027-01-02 11:00', '2027-01-02 17:30');

        $plages = $this->outil('chercher_creneaux', ['du' => '2027-01-02', 'au' => '2027-01-03'])['plages'];

        $this->assertCount(1, $plages);
        $this->assertStringContainsString('T08:00', $plages[0]['debut']);
        $this->assertStringContainsString('T09:00', $plages[0]['fin']);
    }

    public function test_elle_place_les_taches_par_priorite_dans_les_trous(): void
    {
        $this->rendezVous('2026-12-30 08:00', '2026-12-30 10:00');
        $normale = Tache::factory()->create(['priorite' => 3, 'echeance_at' => null]);
        $urgente = Tache::factory()->create(['priorite' => 1, 'echeance_at' => null]);

        $resultat = $this->outil('planifier_taches', ['taches' => [['id' => $normale->id], ['id' => $urgente->id, 'duree_minutes' => 90]]]);

        $this->assertTrue($resultat['ok']);
        $this->assertSame('2026-12-30 10:00', Evenement::query()->where('tache_id', $urgente->id)->sole()->debut_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 11:30', Evenement::query()->where('tache_id', $normale->id)->sole()->debut_at->format('Y-m-d H:i'));
    }

    public function test_une_heure_fixee_est_respectee_et_le_chevauchement_signale(): void
    {
        $this->rendezVous('2026-12-31 15:00', '2026-12-31 16:00', 'Banque NSIA');
        $tache = Tache::factory()->create(['echeance_at' => null]);

        $resultat = $this->outil('planifier_taches', ['taches' => [['id' => $tache->id, 'debut' => '2026-12-31T15:30:00']]]);

        $this->assertSame(['Banque NSIA (15h00–16h00)'], $resultat['places'][0]['chevauche']);
        $this->assertFalse($this->outil('planifier_taches', ['taches' => [['id' => $tache->id, 'debut' => '2026-12-29T15:30:00']]])['ok']);
    }

    public function test_replanifier_deplace_au_lieu_de_doubler(): void
    {
        $tache = Tache::factory()->create(['echeance_at' => null]);
        $this->outil('planifier_taches', ['taches' => [['id' => $tache->id]]]);
        $this->outil('planifier_taches', ['taches' => [['id' => $tache->id]], 'du' => '2026-12-31', 'de' => '14:00']);
        $this->assertSame('2026-12-31 14:00', Evenement::query()->sole()->debut_at->format('Y-m-d H:i'));

        // Deux séances demandées : la première se déplace, la seconde s'ajoute.
        $this->outil('planifier_taches', ['taches' => [['id' => $tache->id], ['id' => $tache->id]]]);
        $this->assertSame(['08:00', '09:00'], Evenement::query()->orderBy('debut_at')->get()->map(fn (Evenement $e): string => $e->debut_at->format('H:i'))->all());
    }

    public function test_un_creneau_qui_ne_bouge_pas_n_est_pas_redonne_et_la_duree_est_gardee(): void
    {
        $a = Tache::factory()->create(['priorite' => 1, 'echeance_at' => null]);
        $b = Tache::factory()->create(['priorite' => 2, 'echeance_at' => null]);
        $this->outil('planifier_taches', ['taches' => [['id' => $a->id, 'duree_minutes' => 120]]]);

        // L'heure demandée pour A est passée : son créneau de 8 h reste à elle.
        $resultat = $this->outil('planifier_taches', ['taches' => [['id' => $a->id, 'debut' => '2026-12-29T08:00:00'], ['id' => $b->id]]]);
        $this->assertSame([], $resultat['places'][0]['chevauche']);
        $this->assertSame('10:00', Evenement::query()->where('tache_id', $b->id)->sole()->debut_at->format('H:i'));

        $this->outil('planifier_taches', ['taches' => [['id' => $a->id]], 'du' => '2026-12-31', 'de' => '8h']);
        $deplace = Evenement::query()->where('tache_id', $a->id)->sole();
        $this->assertSame(['2026-12-31 08:00', '10:00'], [$deplace->debut_at->format('Y-m-d H:i'), $deplace->fin_at->format('H:i')]);
    }

    public function test_une_echeance_n_est_pas_depassee_et_ce_qui_ne_tient_pas_est_dit(): void
    {
        $this->rendezVous('2026-12-30 08:00', '2026-12-30 18:00');
        $tache = Tache::factory()->create(['titre' => 'Déposer la TVA', 'echeance_at' => '2026-12-30 17:00']);
        $faite = Tache::factory()->create(['statut' => StatutTache::Faite]);

        $resultat = $this->outil('planifier_taches', ['taches' => [['id' => $tache->id], ['id' => $faite->id]]]);

        $this->assertFalse($resultat['ok']);
        $this->assertCount(2, $resultat['non_places']);
        $this->assertStringContainsString('avant son échéance', $resultat['resume']);
        $this->assertSame(1, Evenement::query()->count());
    }

    public function test_le_plan_du_jour_ne_touche_pas_a_ce_qui_a_ete_demande(): void
    {
        $tache = Tache::factory()->create(['priorite' => 1, 'echeance_at' => '2026-12-30 23:59']);
        app(PlanDuJour::class)->ajuster();
        $this->assertSame(Evenement::SOURCE_PLAN, Evenement::query()->sole()->source);

        // Le créneau automatique devient celui demandé.
        $this->outil('planifier_taches', ['taches' => [['id' => $tache->id, 'debut' => '2026-12-30T16:00:00']]]);
        app(PlanDuJour::class)->ajuster();

        $evenement = Evenement::query()->sole();
        $this->assertSame(['donalde', '16:00'], [$evenement->source, $evenement->debut_at->format('H:i')]);
    }

    public function test_une_tache_finie_ou_supprimee_libere_ses_creneaux_a_venir(): void
    {
        $finie = Tache::factory()->create(['echeance_at' => null]);
        $supprimee = Tache::factory()->create(['echeance_at' => null]);
        $this->outil('planifier_taches', ['taches' => [['id' => $finie->id], ['id' => $supprimee->id]]]);
        $rendezVous = $this->rendezVous('2026-12-30 16:00', '2026-12-30 17:00');

        $finie->marquerFaite();
        $supprimee->delete();

        $this->assertSame([$rendezVous->id], Evenement::query()->pluck('id')->all());
    }

    public function test_le_bilan_recense_le_passe_et_les_gestes_de_donalde(): void
    {
        $this->rendezVous('2026-12-28 09:00', '2026-12-28 10:30', 'Visite client')->update(['pole' => 'cabinet']);
        $this->outil('creer_evenement', ['titre' => 'Dîner', 'pole' => 'famille', 'debut' => '2026-12-30T20:00:00']);
        $tache = Tache::factory()->create(['titre' => 'Liasse SOTRA']);
        $this->outil('mettre_a_jour_tache', ['id' => $tache->id, 'statut' => 'faite']);

        $bilan = $this->outil('bilan_agenda');
        $this->assertSame(['Visite client'], array_column($bilan['passes'], 'titre'));
        $this->assertSame(['Dîner'], array_column($bilan['a_venir'], 'titre'));
        $this->assertSame(['Cabinet' => 1.5], $bilan['heures_par_pole']);
        $this->assertSame(['Dîner'], array_column($bilan['actions_de_donalde'], 'titre'));

        $faites = $this->outil('lister_taches', ['statut' => 'terminees']);
        $this->assertSame(['Liasse SOTRA'], array_column($faites['taches'], 'titre'));
        $this->assertSame(0, $this->outil('lister_taches')['nombre']);
    }
}

<?php

namespace Modules\Assistant\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Enums\Role;
use Modules\Core\Support\Previsions;
use Modules\Core\Support\Prevu;
use Modules\Finances\Models\PaiementRecurrent;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Travaux\Models\Travail;
use RuntimeException;
use Tests\TestCase;

class VoletTest extends TestCase
{
    use RefreshDatabase;

    private function proprietaire(): User
    {
        return User::factory()->create(['role' => Role::Proprietaire]);
    }

    public function test_en_cours_montre_les_agents_un_par_un_et_les_taches_du_jour(): void
    {
        $this->travelTo(today()->setTime(9, 0));
        config(['travaux.agent.simultanes' => 1]);
        $agent = Travail::factory()->enCours()->create(['titre' => 'Note fiscale']);
        $agent->noterEtape('outil', 'Consulte une page web');
        $agent->save();
        Travail::factory()->create(['titre' => 'Étude des loyers']);
        Travail::factory()->termine()->create(['titre' => 'Charges de décembre', 'reponse' => "**Total** : 12 500 000 FCFA\n\n<script>alert(1)</script>"]);
        Tache::factory()->create(['titre' => 'Comité de direction', 'statut' => StatutTache::EnCours, 'echeance_at' => today()->setTime(16, 0)]);
        $this->actingAs($this->proprietaire());

        $reponse = $this->getJson(route('assistant.volet'))->assertOk()
            ->assertJsonPath('compteurs.agents', 1)->assertJsonPath('compteurs.attente', 1);

        $html = $reponse->json('html');
        foreach (['Note fiscale', 'Consulte une page web', 'Attend une place', 'Charges de décembre', '<strong>Total</strong>', 'Comité de direction'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }
        $this->assertStringNotContainsString('<script>', $html);

        // Volet fermé : les compteurs seuls.
        $this->getJson(route('assistant.volet', ['compteurs' => 1]))->assertOk()->assertJsonPath('html', null)->assertJsonPath('compteurs.agents', 1);
    }

    public function test_le_volet_dit_quand_le_serveur_ne_demarre_pas_les_agents(): void
    {
        Travail::factory()->create(['titre' => 'Étude des loyers']);
        $this->actingAs($this->proprietaire());

        $html = $this->getJson(route('assistant.volet'))->json('html');
        $this->assertStringContainsString('Va démarrer', $html);
        $this->assertStringNotContainsString('places sont prises', $html);
        $this->assertStringNotContainsString('semble arrêtée', $html);

        $this->travel(6)->minutes();
        $this->assertStringContainsString('semble arrêtée', $this->getJson(route('assistant.volet'))->json('html'));
    }

    public function test_les_suggestions_se_reglent_dans_le_volet(): void
    {
        $tache = Tache::factory()->create(['titre' => 'Rappeler SOTRA', 'statut' => StatutTache::AFaire, 'echeance_at' => today()->subDays(3)->setTime(10, 0)]);
        $this->actingAs($this->proprietaire());

        $reponse = $this->getJson(route('assistant.volet', ['onglet' => 'suggerees']))->assertOk()->assertJsonPath('compteurs.suggerees', 1);
        $this->assertStringContainsString('Rappeler SOTRA', $reponse->json('html'));

        $point = "tache:{$tache->id}:{$tache->echeance_at->format('Ymd')}";
        $this->postJson(route('core.suivi.agir'), ['point' => $point, 'action' => 'demain'])->assertOk()->assertJsonPath('ok', true);
        $this->assertTrue($tache->fresh()->echeance_at->isTomorrow());
        $this->postJson(route('core.suivi.agir'), ['point' => $point, 'action' => 'demain'])->assertOk()->assertJsonPath('ok', false);
        $this->postJson(route('core.suivi.ecarter'), ['point' => $point])->assertOk()->assertJsonStructure(['ok', 'message', 'lien']);
        $this->getJson(route('assistant.volet', ['onglet' => 'suggerees']))->assertJsonPath('compteurs.suggerees', 0);

        $this->postJson(route('taches.basculer', $tache))->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(StatutTache::Faite, $tache->fresh()->statut);
    }

    public function test_planifiees_reunit_agenda_taches_paiements_et_rituels_dans_l_ordre(): void
    {
        $this->travelTo(today()->setTime(9, 0));
        $demain = today()->addDay();
        $placee = Tache::factory()->create(['titre' => 'Déclaration TVA', 'echeance_at' => $demain->copy()->setTime(9, 0)]);
        Evenement::factory()->create(['titre' => 'Déclaration TVA', 'tache_id' => $placee->id, 'source' => Evenement::SOURCE_PLAN, 'debut_at' => $demain->copy()->setTime(9, 0), 'fin_at' => $demain->copy()->setTime(10, 0), 'toute_journee' => false]);
        Evenement::factory()->create(['titre' => 'Banque', 'source' => 'manuel', 'debut_at' => $demain->copy()->setTime(11, 0), 'fin_at' => $demain->copy()->setTime(12, 0), 'toute_journee' => false]);
        Evenement::factory()->create(['titre' => 'Trop loin', 'source' => 'manuel', 'debut_at' => today()->addDays(20), 'fin_at' => null]);
        PaiementRecurrent::query()->create(['libelle' => 'Loyer', 'pole' => 'cabinet', 'montant' => 450000, 'prochaine_echeance' => $demain]);
        $this->actingAs($this->proprietaire());

        $html = $this->getJson(route('assistant.volet', ['onglet' => 'planifiees']))->assertOk()->json('html');

        $this->assertStringContainsString('Demain', $html);
        $this->assertStringContainsString('Rapport du soir', $html);
        $this->assertStringNotContainsString('Trop loin', $html);
        // La tâche déjà placée dans l'agenda n'apparaît qu'une fois ; la journée entière passe avant les heures.
        $this->assertSame(1, substr_count($html, '<b>Déclaration TVA</b>'));
        $this->assertLessThan(strpos($html, 'Déclaration TVA'), strpos($html, 'Loyer'));
        $this->assertLessThan(strpos($html, 'Banque'), strpos($html, 'Déclaration TVA'));
    }

    public function test_une_source_en_panne_ne_vide_pas_le_planning(): void
    {
        $previsions = new Previsions;
        $previsions->ajouter('panne', 'Panne', 'alerte', fn () => throw new RuntimeException('hors service'));
        $previsions->ajouter('bonne', 'Bonne', 'agenda', fn (): array => [new Prevu('Banque', now()->addHour(), '/')]);

        $this->assertSame(['Banque'], $previsions->entre(now(), now()->addDay())->pluck('titre')->all());
    }

    public function test_un_collaborateur_ne_voit_ni_les_suggestions_ni_le_planning_ni_les_agents_des_autres(): void
    {
        Travail::factory()->for($this->proprietaire(), 'utilisateur')->enCours()->create(['titre' => 'Confidentiel']);
        Tache::factory()->create(['titre' => 'Tâche privée', 'echeance_at' => today()->subDay()]);
        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur]));

        foreach (['cours', 'suggerees', 'planifiees'] as $onglet) {
            $reponse = $this->getJson(route('assistant.volet', ['onglet' => $onglet]))->assertOk()
                ->assertJsonPath('onglet', 'cours')->assertJsonPath('compteurs.agents', 0)->assertJsonPath('compteurs.suggerees', 0);
            $this->assertStringNotContainsString('Confidentiel', $reponse->json('html'));
            $this->assertStringNotContainsString('Tâche privée', $reponse->json('html'));
        }
        $this->get(route('assistant.index'))->assertOk()->assertDontSee('Suggérées');
        auth()->logout();
        $this->getJson(route('assistant.volet'))->assertUnauthorized();
    }

    public function test_relire_le_volet_n_epuise_pas_le_droit_d_envoyer_un_message(): void
    {
        $this->actingAs($this->proprietaire());
        foreach (range(1, 40) as $releve) {
            $this->getJson(route('assistant.volet', ['compteurs' => 1]))->assertOk();
        }

        $this->postJson(route('assistant.envoyer'), ['message' => 'Bonjour'])->assertOk();
        $this->postJson(route('travaux.store'), ['consigne' => 'trop'])->assertUnprocessable();
    }
}

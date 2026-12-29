<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Agenda\Models\Evenement;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Enums\Pole;
use Modules\Core\Enums\Role;
use Modules\Core\Models\Setting;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Core\Services\Suivi;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Modules\Core\Support\PointAttention;
use Modules\Core\Support\Veilles;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\Mouvement;
use Modules\Finances\Models\PaiementRecurrent;
use Modules\Integrations\Models\MessageWhatsApp;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;
use Modules\Reunions\Models\Reunion;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Models\Tiers;
use RuntimeException;
use Tests\TestCase;

/**
 * Suivi autonome de tout ce qui attend le propriétaire, module par module.
 */
class SuiviTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-22 10:00:00');
        $this->proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
    }

    private function suivi(): Suivi
    {
        return $this->app->make(Suivi::class);
    }

    private function tacheEnRetard(string $titre = 'Relancer SOTRA', array $champs = []): Tache
    {
        return Tache::query()->create(['titre' => $titre, 'pole' => Pole::Cabinet, 'echeance_at' => '2026-12-20 17:00:00', ...$champs]);
    }

    private function whatsApp(string $direction, string $quand, array $champs = []): MessageWhatsApp
    {
        return MessageWhatsApp::query()->create(['direction' => $direction, 'numero' => '2250700000001', 'nom_contact' => 'Awa', 'contenu' => 'Avez-vous le devis ?', 'recu_le' => $quand, ...$champs]);
    }

    /** @return list<string> */
    private function titres(): array
    {
        return $this->suivi()->points()->pluck('titre')->all();
    }

    public function test_chaque_domaine_apporte_ses_points_avec_une_prochaine_etape(): void
    {
        $this->tacheEnRetard();
        Evenement::factory()->create(['titre' => 'Banque', 'debut_at' => '2026-12-23 09:00:00', 'fin_at' => '2026-12-23 10:00:00']);
        Evenement::factory()->create(['titre' => 'Notaire', 'debut_at' => '2026-12-23 09:30:00', 'fin_at' => '2026-12-23 10:30:00']);
        Mission::factory()->create(['tiers_id' => Tiers::factory()->create(['raison_sociale' => 'Konan SARL', 'sigle' => null]), 'echeance_libelle' => 'Déclaration TVA', 'prochaine_echeance' => '2026-12-24']);
        PaiementRecurrent::query()->create(['libelle' => 'Loyer du bureau', 'pole' => Pole::Cabinet, 'montant' => 350000, 'prochaine_echeance' => '2026-12-22']);
        Reunion::factory()->terminee()->create(['titre' => 'Point mensuel']);
        $this->whatsApp('entrant', '2026-12-19 09:00:00');
        Projet::query()->create(['pole' => Pole::Cabinet, 'intitule' => 'Offre 2027', 'etat' => 'actif', 'prochaine_action' => 'Écrire la plaquette', 'prochaine_action_le' => '2026-12-18']);
        Projet::query()->create(['pole' => Pole::Cabinet, 'intitule' => 'Site web', 'etat' => 'actif']);

        $points = $this->suivi()->points();

        foreach (['taches', 'agenda', 'missions', 'finances', 'reunions', 'whatsapp', 'plan'] as $source) {
            $this->assertTrue($points->contains(fn (PointAttention $p): bool => str_contains(mb_strtolower($p->source), $source)), "Aucun point pour {$source} : ".$points->pluck('source')->unique()->join(', '));
        }
        $this->assertSame(8, $points->count(), $points->pluck('titre')->join("\n"));

        $page = $this->actingAs($this->proprietaire)->get(route('core.suivi'))->assertOk();
        foreach (['Relancer SOTRA', 'Konan SARL : Déclaration TVA', 'Loyer du bureau', 'Point mensuel', 'WhatsApp de Awa sans réponse', 'Offre 2027', 'se chevauchent', 'Créer la tâche'] as $texte) {
            $page->assertSee($texte);
        }
        $this->get(route('core.aujourdhui'))->assertOk()->assertSee('À suivre');
    }

    public function test_ce_qui_est_repondu_fait_ou_hors_delai_ne_remonte_pas(): void
    {
        $this->tacheEnRetard(champs: ['statut' => StatutTache::Faite]);
        $this->whatsApp('entrant', '2026-12-19 09:00:00');
        $this->whatsApp('sortant', '2026-12-19 11:00:00');
        $this->whatsApp('entrant', '2026-12-19 11:00:00', ['numero' => '2250700000002', 'est_proprietaire' => true]);
        Mission::factory()->create(['prochaine_echeance' => '2027-01-20']);
        PaiementRecurrent::query()->create(['libelle' => 'Loyer', 'pole' => Pole::Cabinet, 'montant' => 1, 'prochaine_echeance' => '2027-01-22']);
        Evenement::factory()->create(['titre' => 'Banque', 'debut_at' => '2026-12-23 09:00:00', 'fin_at' => '2026-12-23 10:00:00']);
        Evenement::factory()->create(['titre' => 'banque', 'debut_at' => '2026-12-23 09:00:00', 'fin_at' => '2026-12-23 10:00:00']);
        Evenement::factory()->create(['titre' => 'Notaire', 'debut_at' => '2026-12-23 10:00:00', 'fin_at' => '2026-12-23 11:00:00']);

        $this->assertSame([], $this->titres());
    }

    public function test_un_module_en_panne_ne_fait_pas_taire_les_autres(): void
    {
        $this->app->bind('source-en-panne', fn (): SourceDePoints => new class implements SourceDePoints
        {
            public function points(): iterable
            {
                throw new RuntimeException('table absente');
            }
        });
        $this->app->make(Veilles::class)->ajouter('panne', 'Panne', 'source-en-panne');
        $this->tacheEnRetard();

        $this->assertSame(['Relancer SOTRA'], $this->titres());
    }

    public function test_les_rappels_sont_groupes_espaces_et_s_arretent_apres_trois(): void
    {
        $this->tacheEnRetard();
        $this->tacheEnRetard('Signer le bail');

        for ($jour = 0; $jour < 15; $jour++) {
            $this->artisan('donald:notifications:verifier', ['--rappels' => true])->assertSuccessful();
            $this->travel(1)->days();
        }

        $rappels = $this->proprietaire->notifications()->get();
        $this->assertSame(3, $rappels->count());
        $this->assertSame('2 points attendent votre retour', $rappels->first()->data['titre']);
        $this->assertStringContainsString('Signer le bail', $rappels->first()->data['message']);
        $this->assertCount(2, $this->titres(), 'Les points restent listés.');
    }

    public function test_sans_proprietaire_rien_n_est_emis_ni_compte(): void
    {
        $this->proprietaire->forceFill(['actif' => false])->save();
        $this->tacheEnRetard();
        $this->artisan('donald:notifications:verifier', ['--rappels' => true])->assertSuccessful();

        $this->assertDatabaseCount('points_suivis', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_agir_a_l_ecran_execute_la_prochaine_etape_une_seule_fois(): void
    {
        $reunion = Reunion::factory()->terminee()->create();
        $mission = Mission::factory()->create(['prochaine_echeance' => '2026-12-22']);
        $tache = $this->tacheEnRetard();
        $this->actingAs($this->proprietaire);
        $agir = fn (string $point, string $action) => $this->from(route('core.suivi'))->post(route('core.suivi.agir'), compact('point', 'action'))->assertRedirect(route('core.suivi'));

        $agir("reunion:{$reunion->id}", 'taches')->assertSessionHas('succes');
        $agir("reunion:{$reunion->id}", 'taches')->assertSessionHas('alerte');
        $this->assertSame(1, Tache::query()->where('titre', 'like', '%Relancer SOTRA%')->whereKeyNot($tache->id)->count());

        $agir("mission:{$mission->id}:20261222", 'regler')->assertSessionHas('succes');
        $this->assertSame('2027-01-22', $mission->fresh()->prochaine_echeance->toDateString());

        $agir("tache:{$tache->id}:20261220", 'demain')->assertSessionHas('succes');
        $this->assertSame('2026-12-23 17:00', $tache->fresh()->echeance_at->format('Y-m-d H:i'));

        $agir("tache:{$tache->id}:20261220", 'supprimer')->assertSessionHas('alerte');
        $this->assertSame([], $this->titres());
    }

    public function test_l_argent_ne_se_regle_jamais_depuis_le_suivi(): void
    {
        $paiement = PaiementRecurrent::query()->create(['libelle' => 'Loyer', 'pole' => Pole::Cabinet, 'montant' => 350000, 'prochaine_echeance' => '2026-12-22']);
        $point = $this->suivi()->points()->sole();

        $this->assertSame([], $point->actions);
        $this->assertNull($point->regler);
        $this->assertFalse($this->suivi()->agir($point->cle, 'regler')['ok']);
        $this->assertSame('2026-12-22', $paiement->fresh()->prochaine_echeance->toDateString());
        $this->assertSame(0, Mouvement::query()->count());
    }

    public function test_reporter_fait_taire_puis_revenir_et_ecarter_fait_oublier(): void
    {
        $tache = $this->tacheEnRetard();
        $cle = "tache:{$tache->id}:20261220";
        $this->actingAs($this->proprietaire);

        $this->post(route('core.suivi.reporter'), ['point' => $cle, 'jours' => '3'])->assertSessionHas('succes');
        $this->assertSame([], $this->titres());
        $this->get(route('core.suivi'))->assertOk()->assertSee('Relancer SOTRA');
        $this->suivi()->rappeler();
        $this->assertSame(0, $this->proprietaire->notifications()->count());

        $this->travelTo('2026-12-25 10:00:00');
        $this->suivi()->rappeler();
        $this->assertSame(1, $this->proprietaire->notifications()->count());

        $this->post(route('core.suivi.ecarter'), ['point' => $cle])->assertSessionHas('succes');
        $this->assertSame([], $this->titres());
        $this->assertSame(StatutTache::AFaire, $tache->fresh()->statut, 'La tâche elle-même est intacte.');

        // Une nouvelle échéance manquée est un nouveau point.
        $tache->fresh()->update(['echeance_at' => '2026-12-24 17:00:00']);
        $this->assertCount(1, $this->titres());
    }

    public function test_les_outils_donnent_la_liste_a_tous_les_canaux_mais_n_agissent_que_sur_ordre(): void
    {
        $tache = $this->tacheEnRetard();
        $this->whatsApp('entrant', '2026-12-19 09:00:00');
        $outils = $this->app->make(Outils::class);

        $liste = $outils->get('points_a_suivre')->executer([]);
        $this->assertCount(2, $liste['points']);
        $this->assertCount(1, $outils->get('points_a_suivre')->executer(['domaine' => 'WhatsApp'])['points']);

        $ordre = ['point' => "tache:{$tache->id}:20261220", 'action' => 'regler'];
        $this->assertFalse($outils->get('traiter_point_a_suivre')->executer($ordre)['ok']);
        $this->assertNotSame(StatutTache::Faite, $tache->fresh()->statut);

        $conversation = Conversation::query()->create(['titre' => 'Test', 'canal' => 'application']);
        $this->app->make(ContexteOutils::class)->definir($conversation->id, $conversation->ajouter('user', 'C’est fait')->id);
        $this->assertFalse($outils->get('traiter_point_a_suivre')->executer(['action' => 'rappeler', 'quand' => 'n’importe quoi'] + $ordre)['ok']);
        $this->assertTrue($outils->get('traiter_point_a_suivre')->executer($ordre)['ok']);
        $this->assertSame(StatutTache::Faite, $tache->fresh()->statut);

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));
        $this->assertFalse($outils->get('points_a_suivre')->executer([])['ok']);
    }

    public function test_une_habitude_manquee_est_listee_sans_etre_rappelee(): void
    {
        $routine = Routine::query()->create(['pole' => Pole::Cabinet, 'intitule' => 'Lecture', 'etat' => 'en_test', 'demarree_le' => '2026-12-01']);

        $this->assertSame(['Lecture'], $this->titres());
        $this->assertSame(0, $this->suivi()->rappeler());
        $this->assertTrue($this->suivi()->agir("routine:{$routine->id}:20261222", 'pointer')['ok']);
        $this->assertSame([], $this->titres());
    }

    public function test_les_canaux_et_les_heures_se_reglent(): void
    {
        $notification = new RappelAutonomeNotification('Titre', 'Détail', 'suivi', 'https://exemple.test', alerte: true);
        $this->assertSame(['database'], $notification->via($this->proprietaire));

        Setting::ecrire('suivi.rappel_matin', '08:15');
        $this->assertSame('08:15', Setting::lire('suivi.rappel_matin'));
        $this->artisan('schedule:list')->assertSuccessful();
    }

    public function test_seul_le_proprietaire_voit_le_suivi(): void
    {
        $this->tacheEnRetard();
        foreach ([Role::Collaborateur, Role::SuperAdmin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'actif' => true]));
            // Le super administrateur est renvoyé vers sa console, le collaborateur est refusé.
            $this->assertContains($this->get(route('core.suivi'))->status(), [302, 403]);
            $this->assertContains($this->post(route('core.suivi.agir'), ['point' => $this->suivi()->points()->sole()->cle, 'action' => 'regler'])->status(), [302, 403]);
        }
        $this->assertCount(1, $this->titres());
    }

    public function test_a_suivre_classe_ce_qui_arrive_par_temps_restant_sans_le_rappeler(): void
    {
        $tache = fn (string $titre, ?string $quand, Priorite $priorite = Priorite::Normale): Tache => Tache::query()->create(['titre' => $titre, 'pole' => Pole::Cabinet, 'echeance_at' => $quand, 'priorite' => $priorite]);
        $this->tacheEnRetard();
        $tache('Signer la paie', '2026-12-22 17:00:00');
        $tache('Vérifier la panne', '2026-12-23 12:00:00', Priorite::Urgente);
        $tache('Déposer la TVA', '2026-12-31 12:00:00', Priorite::Haute);
        $tache('Ranger le bureau', '2026-12-31 12:00:00');
        $tache('Choisir le prestataire', null, Priorite::Haute);
        $tache('Trier les photos', null);
        Evenement::factory()->create(['titre' => 'Banque', 'debut_at' => '2026-12-24 09:00:00', 'fin_at' => '2026-12-24 10:00:00']);
        Evenement::factory()->protege()->create(['titre' => 'Culte', 'debut_at' => '2026-12-27 09:00:00', 'fin_at' => '2026-12-27 11:00:00']);
        PaiementRecurrent::query()->create(['libelle' => 'Loyer', 'pole' => Pole::Cabinet, 'montant' => 350000, 'prochaine_echeance' => '2026-12-30']);
        Mission::factory()->create(['tiers_id' => Tiers::factory()->create(['raison_sociale' => 'Konan SARL', 'sigle' => null]), 'echeance_libelle' => 'Bilan', 'prochaine_echeance' => '2026-12-29']);
        Mouvement::query()->create(['compte_id' => Compte::query()->create(Compte::parDefaut()[0])->id, 'date' => '2026-12-20', 'sens' => 'decaissement', 'montant' => 5000, 'valide' => false]);

        $this->assertSame([
            'retard' => ['Relancer SOTRA'],
            'jour' => ['Signer la paie'],
            'cinq' => ['Vérifier la panne', 'Banque'],
            'dix' => ['Konan SARL : Bilan', 'Loyer : 350 000 FCFA', 'Déposer la TVA'],
            'decider' => ['Choisir le prestataire', 'Un mouvement attend votre validation'],
        ], $this->suivi()->parDelai()->map(fn ($points): array => $points->map(fn (PointAttention $p): string => preg_replace('/\s/u', ' ', $p->titre))->all())->all());

        $this->actingAs($this->proprietaire)->get(route('core.suivi'))->assertOk()
            ->assertSeeInOrder(['En retard de 2 jours', 'Relancer SOTRA', 'Dans 7 heures', 'Signer la paie', 'Demain 12h00', 'Vérifier la panne', 'Dans 9 jours', 'Déposer la TVA', 'À confirmer', 'Choisir le prestataire'])
            ->assertDontSee('Rien en retard');

        // Seuls le retard et le mouvement à valider sont des demandes ; le reste est montré, pas rappelé.
        $this->assertSame(['Relancer SOTRA', 'Un mouvement attend votre validation'], collect($this->titres())->sort()->values()->all());
        $this->artisan('donald:notifications:verifier')->assertSuccessful();
        $this->assertSame(0, $this->proprietaire->notifications()->count());

        $liste = $this->app->make(Outils::class)->get('points_a_suivre')->executer([]);
        $this->assertSame('Demain 12h00', collect($liste['points'])->firstWhere('titre', 'Vérifier la panne')['temps_restant']);
        $cle = collect($liste['points'])->firstWhere('titre', 'Vérifier la panne')['point'];
        $this->post(route('core.suivi.agir'), ['point' => $cle, 'action' => 'regler'])->assertSessionHas('succes');
        $this->assertSame(StatutTache::Faite, Tache::query()->firstWhere('titre', 'Vérifier la panne')->statut);
    }

    public function test_une_page_vide_dit_ce_qui_a_ete_regarde(): void
    {
        $this->actingAs($this->proprietaire)->get(route('core.suivi'))->assertOk()
            ->assertSee('aucune échéance dans les dix prochains jours')->assertSee('tâches')->assertSee(route('core.mes-connexions'));
    }
}

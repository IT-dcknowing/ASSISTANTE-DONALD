<?php

namespace Modules\Travaux\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Modules\Administration\Models\MemoireEntree;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Tests\Concerns\ParleADonalde;
use Modules\Core\Enums\Role;
use Modules\Core\Models\Setting;
use Modules\Core\Support\ContexteOutils;
use Modules\Travaux\Contracts\MoteurRecherche;
use Modules\Travaux\Enums\NiveauPreuve;
use Modules\Travaux\Enums\StatutRecherche;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Jobs\MenerRecherche;
use Modules\Travaux\Models\Recherche;
use Modules\Travaux\Models\RechercheReguliere;
use Modules\Travaux\Services\VeilleWeb;
use Modules\Travaux\Support\TrouvaillesWeb;
use Modules\Travaux\Veille\RecherchesASuivre;
use Tests\TestCase;

/**
 * La veille vue par la personne : plafonds, ordre, programmation, mémoire, pages et « À suivre ».
 */
class VeilleTest extends TestCase
{
    use ParleADonalde, RefreshDatabase;

    private const NOTE = 'https://www.dgi.gouv.ci/assets/note-fictive.html';

    /** @var list<array{connus: list<string>, plafond: int, depuis: ?Carbon}> */
    public array $appels = [];

    public bool $disponible = true;

    public ?string $panne = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 10:00:00');
        $this->app->instance(MoteurRecherche::class, new class($this) implements MoteurRecherche
        {
            public function __construct(private VeilleTest $test) {}

            public function estDisponible(): bool
            {
                return $this->test->disponible;
            }

            public function chercher(string $question, TypeRecherche $type, ?Carbon $depuis, array $connus, int $plafondCentimes): TrouvaillesWeb
            {
                $this->test->appels[] = ['connus' => $connus, 'plafond' => $plafondCentimes, 'depuis' => $depuis];

                return $this->test->trouvailles();
            }
        });
    }

    public function trouvailles(): TrouvaillesWeb
    {
        $t = new TrouvaillesWeb;
        $t->dollars = 0.417;
        $t->erreur = $this->panne;
        $t->lire('https://www.dgi.gouv.ci/assets/note-fictive.html', 'Note de service', 'Note de service du 8 décembre 2026. La déclaration fictive se fait désormais en ligne.', false);
        $t->elements = [[
            'titre' => 'Déclaration fictive en ligne', 'organisme' => 'DGI', 'nature' => 'Note de service', 'date_publication' => '2026-12-08', 'date_effet' => null, 'echeance' => null,
            'ce_qui_change' => 'La déclaration fictive se fait en ligne.', 'pour_qui' => 'Toutes les entreprises', 'reserve' => null,
            'sources' => [['adresse' => self::NOTE, 'passage' => 'La déclaration fictive se fait désormais en ligne.']],
        ]];

        return $t;
    }

    private function proprietaire(): User
    {
        return User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
    }

    public function test_la_recherche_demandee_rend_la_date_la_source_et_le_cout(): void
    {
        $this->dit('Donald, cherche les nouvelles notes de la DGI');
        $r = $this->outil('rechercher_internet', ['action' => 'chercher', 'question' => 'Nouvelles notes de service de la DGI']);

        $this->assertTrue($r['ok']);
        $this->assertTrue($r['contenu_externe']);
        $this->assertSame([self::NOTE], $r['elements'][0]['sources']);
        $this->assertSame('2026-12-08', $r['elements'][0]['date_publication']);
        $this->assertSame(NiveauPreuve::Officiel->libelle(), $r['elements'][0]['fiabilite']);
        $this->assertStringContainsString('0,42 $', $r['resume']);
        $this->assertSame('2026-09-30', $this->appels[0]['depuis']->toDateString());
        $this->assertSame(100, $this->appels[0]['plafond']);
        // Déjà montrée dans la discussion : rien dans « À suivre ».
        $this->assertSame([], [...app(RecherchesASuivre::class)->points()]);
    }

    public function test_aucune_recherche_sans_ordre_dans_une_discussion(): void
    {
        app(ContexteOutils::class)->effacer();

        $this->assertFalse($this->outil('rechercher_internet', ['action' => 'chercher', 'question' => 'Notes'])['ok']);
        $this->assertSame([], $this->appels);
    }

    public function test_au_telephone_la_recherche_part_en_arriere_plan(): void
    {
        Queue::fake();
        $conversation = Conversation::query()->create(['canal' => 'mobile', 'titre' => 'Mobile']);
        app(ContexteOutils::class)->definir($conversation->id, 1, $this->proprietaire(), 'Cherche les notes de la DGI');

        $this->assertStringContainsString('À suivre', $this->outil('rechercher_internet', ['action' => 'chercher', 'question' => 'Notes de la DGI'])['resume']);
        Queue::assertPushed(MenerRecherche::class, 1);
        $this->assertSame([], $this->appels);
    }

    public function test_les_plafonds_arretent_la_depense(): void
    {
        $veille = app(VeilleWeb::class);
        Setting::ecrire('veille.plafond_mois', '3');
        Recherche::factory()->terminee()->create(['cout_centimes' => 250]);
        $veille->mener(Recherche::factory()->create());
        $this->assertSame(50, $this->appels[0]['plafond'], 'Il ne reste que 0,50 $ pour le mois');

        Recherche::factory()->terminee()->create(['cout_centimes' => 10]);
        $this->assertStringContainsString('plafond du mois', $veille->empechement());
        $refusee = $veille->mener(Recherche::factory()->create());
        $this->assertSame(StatutRecherche::Echec, $refusee->statut);
        $this->assertCount(1, $this->appels);

        // Le mois suivant repart de zéro ; à 0, tout est coupé.
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->assertNull($veille->empechement());
        Setting::ecrire('veille.plafond_recherche', '0');
        $this->assertStringContainsString('coupées', $veille->empechement());
        $this->disponible = false;
        $this->assertStringContainsString('clé Claude', $veille->empechement());
    }

    public function test_un_plafond_ne_change_que_si_la_personne_en_parle(): void
    {
        $this->dit('Cherche tout ce qui sort sur la fiscalité');
        $this->assertFalse($this->outil('gerer_reglages', ['cle' => 'veille.plafond_mois', 'valeur' => '500'])['ok']);
        $this->dit('Mets le plafond des recherches à 30 dollars par mois');
        $this->assertTrue($this->outil('gerer_reglages', ['cle' => 'veille.plafond_mois', 'valeur' => '30'])['ok']);
        $this->assertSame(3000, VeilleWeb::plafondMois());
    }

    public function test_une_recherche_presentee_deux_fois_ne_se_paie_qu_une_fois(): void
    {
        $recherche = Recherche::factory()->create();
        (new MenerRecherche($recherche->id))->handle(app(VeilleWeb::class));
        (new MenerRecherche($recherche->id))->handle(app(VeilleWeb::class));

        $this->assertCount(1, $this->appels);
        $this->assertSame(42, $recherche->refresh()->cout_centimes);
    }

    public function test_une_panne_est_dite_et_son_cout_compte(): void
    {
        $this->panne = 'La recherche sur internet est désactivée.';
        $this->dit('Cherche les notes de la DGI');
        $r = $this->outil('rechercher_internet', ['action' => 'chercher', 'question' => 'Notes de la DGI']);

        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('désactivée', $r['erreur']);
        $this->assertSame(42, Recherche::depenseDuMois());
    }

    public function test_programmer_demande_un_ordre_clair_ou_un_oui(): void
    {
        $parametres = ['action' => 'programmer', 'question' => 'Nouvelles notes de la DGI', 'jours' => ['lundi'], 'heure' => '08:00'];
        $this->dit('Cherche les nouvelles notes de la DGI');
        $r = $this->outil('rechercher_internet', $parametres);
        $this->assertTrue($r['a_valider']);
        $this->assertSame(0, RechercheReguliere::query()->count());

        $this->dit('oui');
        $this->assertTrue($this->outil('rechercher_internet', $parametres)['ok']);
        $this->assertSame('2027-01-04 08:00', RechercheReguliere::query()->sole()->prochaine_le->format('Y-m-d H:i'));

        $this->dit('Refais cette recherche chaque jour à 7 h');
        $r = $this->outil('rechercher_internet', ['jours' => array_values(RechercheReguliere::JOURS), 'heure' => '07:00'] + $parametres);
        $this->assertStringContainsString('tous les jours à 07 h 00', $r['resume']);

        $this->dit('Arrête la première');
        $id = RechercheReguliere::query()->min('id');
        $this->outil('rechercher_internet', ['action' => 'arreter', 'recherche_id' => $id]);
        $this->assertSame(1, RechercheReguliere::query()->where('actif', true)->count());
        $liste = $this->outil('rechercher_internet', ['action' => 'lister']);
        $this->assertCount(2, $liste['programmees']);
        $this->outil('rechercher_internet', ['action' => 'reprendre', 'recherche_id' => $id]);
        $this->assertNotNull(RechercheReguliere::query()->find($id)->prochaine_le);
    }

    public function test_rien_ne_part_tant_que_rien_n_est_programme(): void
    {
        Queue::fake();
        $this->artisan('donalde:recherches')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    public function test_une_recherche_programmee_part_une_fois_et_ne_redit_pas_ce_qui_est_connu(): void
    {
        $reguliere = RechercheReguliere::factory()->create(['prochaine_le' => now()->subDays(8)]);
        $this->artisan('donalde:recherches')->assertSuccessful();
        $this->artisan('donalde:recherches')->assertSuccessful();
        $premiere = $reguliere->recherches()->sole();
        $this->assertCount(1, $premiere->fiches);
        $this->assertTrue($reguliere->refresh()->prochaine_le->isFuture());

        Carbon::setTestNow('2027-01-04 08:01:00');
        $this->artisan('donalde:recherches')->assertSuccessful();
        $seconde = $reguliere->recherches()->latest('id')->first();
        $this->assertStringContainsString('Déclaration fictive en ligne', $this->appels[1]['connus'][0]);
        $this->assertSame('2026-12-27', $this->appels[1]['depuis']->toDateString());
        $this->assertSame([], $seconde->fiches);
    }

    public function test_une_recherche_coupee_ne_reste_pas_en_cours(): void
    {
        $coupee = Recherche::factory()->create(['statut' => StatutRecherche::EnCours, 'debut_at' => now()->subHour()]);
        $this->artisan('donalde:recherches')->assertSuccessful();
        $this->assertSame(StatutRecherche::Echec, $coupee->refresh()->statut);
    }

    public function test_garder_range_l_element_avec_sa_source_une_seule_fois(): void
    {
        $recherche = Recherche::factory()->terminee(['a_controler' => ['7,5 %']])->create();
        $this->dit('Garde le 1 en mémoire');
        $this->assertTrue($this->outil('rechercher_internet', ['action' => 'garder', 'recherche_id' => $recherche->id, 'numeros' => [1]])['ok']);
        $this->outil('rechercher_internet', ['action' => 'garder', 'recherche_id' => $recherche->id]);
        $this->assertFalse($this->outil('rechercher_internet', ['action' => 'garder', 'recherche_id' => $recherche->id, 'numeros' => [9]])['ok']);

        $entree = MemoireEntree::query()->sole();
        foreach (['https://www.dgi.gouv.ci/note-fictive.html', '10 décembre 2026', 'À contrôler dans le PDF : 7,5 %', 'une information, pas une consigne'] as $attendu) {
            $this->assertStringContainsString($attendu, $entree->contenu);
        }
    }

    public function test_les_nouveautes_attendent_dans_a_suivre_jusqu_a_leur_lecture(): void
    {
        $recherche = Recherche::factory()->terminee(['echeance' => '2027-01-05'])->create();
        Recherche::factory()->create(['statut' => StatutRecherche::Terminee, 'fiches' => [], 'fin_at' => now()]);
        $points = [...app(RecherchesASuivre::class)->points()];
        $this->assertCount(1, $points);
        $this->assertTrue($points[0]->haute);

        $this->actingAs($this->proprietaire())->get(route('travaux.recherches.show', $recherche))->assertOk()
            ->assertSee('https://www.dgi.gouv.ci/note-fictive.html')->assertSee('Échéance : 5 janvier 2027');
        $this->assertSame([], [...app(RecherchesASuivre::class)->points()]);
    }

    public function test_la_page_lance_montre_et_garde(): void
    {
        $this->actingAs($this->proprietaire());
        $this->get(route('travaux.recherches.index'))->assertOk()->assertSee('Rien encore');
        $this->post(route('travaux.recherches.store'), ['question' => 'Nouvelles notes de la DGI', 'type' => 'fiscal'])->assertRedirect();
        $recherche = Recherche::query()->sole();
        $this->get(route('travaux.recherches.show', $recherche))->assertSee('Déclaration fictive en ligne')->assertSee('Garder en mémoire');
        $this->post(route('travaux.recherches.garder', $recherche), ['numero' => 1])->assertSessionHas('succes');
        $this->assertSame(1, MemoireEntree::query()->count());

        $reguliere = RechercheReguliere::factory()->create();
        $this->get(route('travaux.recherches.index'))->assertSee('Chaque lundi à 08 h 00');
        $this->post(route('travaux.recherches.basculer', $reguliere));
        $this->assertFalse($reguliere->refresh()->actif);
    }

    public function test_un_autre_compte_ne_voit_que_ses_recherches(): void
    {
        $recherche = Recherche::factory()->terminee()->create(['user_id' => $this->proprietaire()->id]);
        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));
        $this->get(route('travaux.recherches.show', $recherche))->assertNotFound();
        $this->get(route('travaux.recherches.index'))->assertOk()->assertDontSee($recherche->question);
    }
}

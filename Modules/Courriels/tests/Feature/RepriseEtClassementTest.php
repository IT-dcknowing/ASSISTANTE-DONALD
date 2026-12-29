<?php

namespace Modules\Courriels\Tests\Feature;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Enums\Role;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Veilles;
use Modules\Courriels\Contracts\BoiteAvecHistorique;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Courriels\Models\RegleCourriel;
use Modules\Courriels\Models\RepriseCourriels;
use Modules\Courriels\Models\ResumeAnciens;
use Modules\Courriels\Services\AnciensCourriels;
use Modules\Courriels\Services\Classement;
use Modules\Courriels\Services\Releve;
use Modules\Courriels\Services\Reprise;
use Modules\Courriels\Services\Tri;
use Modules\Tiers\Models\Tiers;
use RuntimeException;
use Tests\TestCase;

/**
 * Relire les mails d'un mois sans doublon, et n'appeler « client » qu'un client.
 */
class RepriseEtClassementTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<int> messages téléchargés par la reprise */
    public array $telecharges = [];

    /** @var list<string> sujets confiés à la lecture, un par un */
    public array $expliques = [];

    /** @var list<list<string>> sujets lus ensemble, un groupe par appel */
    public array $groupes = [];

    /** @var list<list<array<string, string>>> messages confiés au résumé unique */
    public array $resumes = [];

    /** Sujet qui rend illisible la réponse du groupe où il se trouve. */
    public ?string $difficile = null;

    public ?int $bloque = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-29 10:00'));
        config(['courriels.reprise.par_passage' => 4]);
        $this->resumeur();
    }

    /**
     * @param  array<int, string>  $dates  uid => date de réception
     * @param  array<int, string>  $envoyes
     */
    private function boite(array $dates, array $envoyes = []): void
    {
        $this->app->instance(BoiteMail::class, new class($dates, $envoyes, $this) implements BoiteAvecHistorique, BoiteMail
        {
            /**
             * @param  array<int, string>  $dates
             * @param  array<int, string>  $envoyes
             */
            public function __construct(private array $dates, private array $envoyes, private RepriseEtClassementTest $test) {}

            public function estConfiguree(): bool
            {
                return true;
            }

            public function dossier(): string
            {
                return 'INBOX';
            }

            public function relever(?int $dernierUid, Carbon $depuis, int $maximum): array
            {
                return collect($this->dates)->filter(fn (string $d, int $uid): bool => $dernierUid === null ? Carbon::parse($d)->gte($depuis) : $uid > $dernierUid)
                    ->map(fn (string $d, int $uid): array => ['uid' => $uid, 'brut' => $this->brut($uid, $d)])->values()->all();
            }

            public function reprendre(Carbon $depuis, Closure $choisir, int $secondes, bool $envoyes = false): ?array
            {
                $source = $envoyes ? $this->envoyes : $this->dates;
                $uids = collect($source)->filter(fn (string $d): bool => Carbon::parse($d)->gte($depuis))->keys()->sort()->values()->all();

                $lus = [];
                foreach ($choisir($uids) as $uid) {
                    // Comme le vrai client : ce qui précède le message bloquant est rendu.
                    if ($uid === $this->test->bloque) {
                        return $lus !== [] ? $lus : throw new RuntimeException('Message illisible.');
                    }
                    if (! $envoyes) {
                        $this->test->telecharges[] = $uid;
                    }
                    $lus[] = ['uid' => $uid, 'brut' => $this->brut($uid, $source[$uid])];
                }

                return $lus;
            }

            private function brut(int $uid, string $date): string
            {
                return "From: Awa <awa@alpha.test>\r\nTo: moi@exemple.test\r\nSubject: Message {$uid}\r\nDate: ".Carbon::parse($date)->toRfc2822String()."\r\nMessage-ID: <{$uid}@alpha.test>\r\n\r\nBonjour {$uid}\r\n";
            }
        });
    }

    private function resumeur(): void
    {
        $this->app->instance(Resumeur::class, new class($this) implements Resumeur
        {
            public function __construct(private RepriseEtClassementTest $test) {}

            public function estDisponible(): bool
            {
                return true;
            }

            public function analyser(array $courriel, array $reperes = [], array $documents = []): ?array
            {
                $this->test->expliques[] = $courriel['sujet'];

                return ['resume' => 'Résumé de '.$courriel['sujet'], 'explication' => 'Tout ce qu’il faut savoir.', 'categorie' => 'client', 'attendu' => 'reponse', 'action' => 'Répondre', 'propositions' => [['type' => 'tache', 'titre' => 'Rappeler Awa', 'pole' => 'cabinet']]];
            }

            public function detailler(string $expediteur, string $sujet, string $corps, ?string $question = null, array $documents = []): ?string
            {
                return null;
            }

            public function lireEnsemble(array $courriels): ?array
            {
                $this->test->groupes[] = array_column($courriels, 'sujet');
                if (in_array($this->test->difficile, array_column($courriels, 'sujet'), true)) {
                    return null;
                }

                return array_map(fn (array $c): array => ['resume' => 'En bref : '.$c['sujet'], 'categorie' => 'client', 'urgence' => 'normale', 'attendu' => 'reponse', 'action' => 'Répondre à Awa', 'echeance' => '2027-01-15', 'signal' => null, 'signal_extrait' => null, 'suspect' => false], $courriels);
            }

            public function resumerEnsemble(string $periode, array $messages): ?array
            {
                $this->test->resumes[] = $messages;

                return ['synthese' => "Un mois calme, {$periode}.", 'fait' => ['Le relevé a été envoyé à Awa.']];
            }

            public function synthetiser(string $expediteur, array $messages): ?string
            {
                return null;
            }
        });
    }

    private function relever(int $fois = 1): void
    {
        for ($i = 0; $i < $fois; $i++) {
            $this->artisan('donald:courriels:relever')->assertSuccessful();
        }
    }

    private function proprietaire(): User
    {
        return User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
    }

    /**
     * @return array<int, string>
     */
    private function decembre(): array
    {
        return collect(range(1, 12))->mapWithKeys(fn (int $n): array => [100 + $n => '2026-12-'.sprintf('%02d', $n * 2).' 09:00'])->all() + [50 => '2026-11-20 09:00'];
    }

    public function test_une_boite_deja_lue_est_reprise_sur_un_mois_par_petits_lots_et_sans_doublon(): void
    {
        $this->boite($this->decembre());
        // Boîte reliée depuis longtemps : les deux derniers messages sont déjà rangés.
        foreach ([111, 112] as $uid) {
            Courriel::factory()->create(['uid' => $uid, 'message_id' => "<{$uid}@alpha.test>", 'recu_le' => '2026-12-24 09:00', 'analyse_le' => now()]);
        }

        $this->relever();
        $this->assertSame([110, 109, 108, 107], $this->telecharges);
        $reprise = RepriseCourriels::query()->where('dossier', 'INBOX')->sole();
        $this->assertSame([12, 6], [$reprise->total, $reprise->restants]);
        $this->assertNull($reprise->terminee_le);

        $this->relever(4);
        $this->assertSame([110, 109, 108, 107, 106, 105, 104, 103, 102, 101], $this->telecharges);
        $this->assertSame(12, Courriel::query()->count());
        $this->assertNotNull($reprise->fresh()->terminee_le);
        $this->assertSame(0, Courriel::query()->where('uid', 50)->count());
        $this->assertSame(10, Courriel::query()->where('ancien', true)->count());
    }

    public function test_apres_une_remise_a_neuf_le_mois_revient_en_entier(): void
    {
        $this->boite($this->decembre());
        BoiteMailConfig::query()->delete();

        $this->relever(5);

        $this->assertSame(12, Courriel::query()->count());
        $this->assertSame(12, Courriel::query()->distinct()->count('message_id'));
        $this->assertTrue(app(Reprise::class)->etat()['terminee']);
    }

    public function test_un_mois_est_relu_une_seule_fois_puis_seuls_les_nouveaux_mails(): void
    {
        $this->assertSame('2026-11-29', Reprise::debut()->toDateString());
        $this->assertSame('2026-02-28', $this->travelTo(Carbon::parse('2026-03-31'), fn () => Reprise::debut()->toDateString()));

        $dates = $this->decembre() + [60 => '2026-11-28 09:00', 61 => '2026-11-29 09:00'];
        $this->boite($dates);
        $this->relever(6);
        $this->assertEqualsCanonicalizing([61, ...range(101, 112)], Courriel::query()->pluck('uid')->all());
        $this->assertTrue(app(Reprise::class)->etat()['terminee']);

        // Des semaines plus tard, seuls les messages arrivés depuis sont lus, même après une longue coupure.
        $this->telecharges = [];
        $this->travelTo(Carbon::parse('2027-02-20 10:00'));
        $this->boite($dates + [113 => '2027-01-03 09:00', 114 => '2027-02-19 09:00']);
        $this->relever(4);

        $this->assertSame([], $this->telecharges);
        $this->assertSame(15, Courriel::query()->count());
        $this->assertSame('2026-11-29', RepriseCourriels::query()->where('dossier', 'INBOX')->sole()->depuis->toDateString());
        $lus = [...$this->expliques, ...array_merge(...$this->groupes)];
        $this->assertCount(15, $lus);
        $this->assertSame($lus, array_unique($lus));
    }

    public function test_un_mail_sans_identifiant_recu_par_deux_boites_n_est_explique_qu_une_fois(): void
    {
        $brut = fn (string $texte): string => "From: Awa <awa@alpha.test>\r\nTo: moi@exemple.test\r\nSubject: Pièces\r\nDate: Mon, 28 Dec 2026 09:00:00 +0000\r\n\r\n{$texte}\r\n";
        $autre = BoiteMailConfig::query()->create(['fournisseur' => 'dck', 'libelle' => 'Autre', 'serveur' => 'mail.exemple.test', 'port' => 993, 'identifiant' => 'autre@exemple.test', 'actif' => false]);
        $releve = app(Releve::class);

        $this->assertTrue($releve->ranger(['uid' => 1, 'brut' => $brut('Bonjour')], 'INBOX', null));
        $this->assertFalse($releve->ranger(['uid' => 7, 'brut' => $brut('Bonjour')], $autre->dossierCle(), $autre));
        $this->assertTrue($releve->ranger(['uid' => 8, 'brut' => $brut('Autre texte')], $autre->dossierCle(), $autre));

        app(Tri::class)->trierEnAttente();
        $this->assertCount(2, $this->expliques);
    }

    public function test_un_message_illisible_est_saute_apres_trois_essais(): void
    {
        $this->boite($this->decembre());
        $this->bloque = 108;

        $this->relever(12);

        $this->assertSame(11, Courriel::query()->count());
        $this->assertSame(1, app(Reprise::class)->etat()['sautes']);
        $this->assertTrue(app(Reprise::class)->etat()['terminee']);
    }

    public function test_les_messages_envoyes_sont_relus_d_abord(): void
    {
        $this->boite($this->decembre(), [5 => '2026-12-05 08:00', 6 => '2026-12-06 08:00']);

        $this->relever();

        $this->assertSame(2, CourrielEnvoye::query()->count());
        $this->assertStringContainsString('sur 12', $this->actingAs($this->proprietaire())->get(route('courriels.index'))->assertOk()->getContent());
    }

    public function test_les_anciens_mails_sont_lus_ensemble_et_donnent_un_seul_resume(): void
    {
        // La boîte vient d'être reliée : même les messages de la semaine étaient déjà là.
        $this->boite($this->decembre() + [113 => '2026-12-28 09:00'], []);
        config(['courriels.reprise.par_passage' => 60]);
        $this->relever(2);

        $this->assertSame([], $this->expliques);
        $this->assertSame(0, Courriel::query()->where('ancien', false)->count());
        $this->assertSame(Courriel::query()->count(), count(array_merge(...$this->groupes)));
        $this->assertCount(1, $this->resumes);
        $this->assertSame(['date', 'expediteur', 'sujet', 'resume', 'suivi'], array_keys($this->resumes[0][0]));

        // Ils restent classés et suivis, avec leur échéance, sans explication ni proposition.
        $courriel = Courriel::query()->first();
        $this->assertSame([CategorieCourriel::AConfirmer, 'a_traiter', 'Répondre à Awa', '2027-01-15', null, 0], [$courriel->categorie, $courriel->suivi->value, $courriel->action, $courriel->echeance_le->toDateString(), $courriel->explication, $courriel->propositions()->count()]);

        // Rien ne se relit ni ne se repaie ensuite ; un nouveau mail, lui, est expliqué seul.
        $groupes = count($this->groupes);
        $this->travel(3)->hours();
        $this->boite($this->decembre() + [113 => '2026-12-28 09:00', 114 => '2026-12-29 12:00']);
        $this->relever(2);
        $this->assertCount($groupes, $this->groupes);
        $this->assertCount(1, $this->resumes);
        $this->assertSame(['Message 114'], $this->expliques);
    }

    public function test_le_resume_s_ouvre_s_annonce_une_fois_et_se_lit_dans_la_discussion(): void
    {
        $this->boite($this->decembre());
        config(['courriels.reprise.par_passage' => 60]);
        $proprietaire = $this->proprietaire();
        $this->actingAs($proprietaire)->get(route('courriels.anciens'))->assertOk()->assertSee('Pas encore de résumé');
        $this->relever(2);

        $point = app(Veilles::class)->points('resume-anciens')[0];
        $this->assertSame([route('courriels.anciens'), true], [$point->lien, $point->immediat]);
        $this->get(route('courriels.index'))->assertOk()->assertSee('Le résumé de vos anciens mails est prêt');
        $this->get(route('courriels.anciens'))->assertOk()->assertSee('Un mois calme, du 29 novembre au 24 décembre 2026.')->assertSee('Le relevé a été envoyé à Awa.')->assertSee('Répondre à Awa')->assertSee('Avant le 15 janvier');
        $this->assertSame([], app(Veilles::class)->points('resume-anciens'));
        $this->get(route('courriels.index'))->assertDontSee('est prêt')->assertSee(route('courriels.anciens'));

        $lu = app(Outils::class)->get('resume_anciens_courriels')->executer([]);
        $this->assertSame([true, ['Le relevé a été envoyé à Awa.'], 12], [$lu['ok'], $lu['ce_qui_a_ete_fait'], count($lu['ce_qui_attend'])]);
        $this->assertStringNotContainsString('calme', (string) DB::table('resumes_anciens_courriels')->value('contenu'));

        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]))->get(route('courriels.anciens'))->assertRedirect();
    }

    public function test_un_ancien_mail_s_explique_a_la_demande_une_seule_fois(): void
    {
        $courriel = Courriel::factory()->aTraiter()->create(['ancien' => true, 'explication' => null, 'analyse_le' => now(), 'resume' => 'En bref.']);
        $this->actingAs($this->proprietaire())->get(route('courriels.show', $courriel))->assertOk()->assertSee('Expliquer ce mail');

        $this->post(route('courriels.documents', $courriel))->assertSessionHas('succes');
        $this->assertSame('Tout ce qu’il faut savoir.', $courriel->fresh()->explication);
        $this->assertSame(['Rappeler Awa'], $courriel->propositions()->pluck('titre')->all());
        $this->get(route('courriels.show', $courriel))->assertDontSee('Expliquer ce mail');

        $outil = app(Outils::class)->get('lire_contenu_courriel');
        $this->assertSame('Tout ce qu’il faut savoir.', $outil->executer(['courriel_id' => $courriel->id])['contenu']);
        $this->assertCount(1, $this->expliques);
    }

    public function test_un_mail_difficile_ne_prive_pas_les_autres_de_lecture(): void
    {
        Courriel::factory()->count(7)->sequence(fn ($s): array => ['sujet' => "Mail {$s->index}"])->create(['ancien' => true, 'recu_le' => now()->subDays(9)]);
        $this->difficile = 'Mail 3';

        $this->assertSame(6, app(Tri::class)->lireAnciens());
        $this->assertSame(['Mail 3'], Courriel::query()->whereNull('analyse_le')->pluck('sujet')->all());
        app(Tri::class)->lireAnciens();
        app(Tri::class)->lireAnciens();
        $this->assertFalse(Reprise::aLire()->exists());
    }

    public function test_une_boite_bloquee_ne_retient_pas_le_resume_et_une_autre_boite_le_fait_refaire(): void
    {
        Courriel::factory()->create(['ancien' => true, 'recu_le' => now()->subDays(9), 'analyse_le' => now(), 'resume' => 'Le bail est signé.']);
        $finie = RepriseCourriels::query()->create(['dossier' => 'b1:INBOX', 'depuis' => '2026-11-29', 'total' => 1, 'terminee_le' => now()]);
        $bloquee = RepriseCourriels::query()->create(['dossier' => 'b2:INBOX', 'depuis' => '2026-11-29', 'total' => 9, 'restants' => 9]);
        $this->assertNull(app(AnciensCourriels::class)->resumer());

        $this->travel(3)->hours();
        $premier = app(AnciensCourriels::class)->resumer();
        $this->assertNotNull($premier);
        $this->assertNull(app(AnciensCourriels::class)->resumer());

        $this->travel(1)->hours();
        $bloquee->update(['restants' => 0, 'terminee_le' => now()]);
        $second = app(AnciensCourriels::class)->resumer();
        $this->assertNotSame($premier->id, $second->id);
        $this->assertSame(1, ResumeAnciens::query()->count());
        $this->assertCount(2, $this->resumes);
    }

    public function test_un_garde_fou_limite_les_anciens_mails_lus_par_jour(): void
    {
        config(['courriels.reprise.par_jour' => 3]);
        Courriel::factory()->count(8)->create(['ancien' => true, 'recu_le' => now()->subDays(9)]);

        app(Tri::class)->lireAnciens();
        app(Tri::class)->lireAnciens();
        $this->assertSame([3], array_map(count(...), $this->groupes));

        $this->travel(1)->days();
        app(Tri::class)->lireAnciens();
        $this->assertSame([3, 3], array_map(count(...), $this->groupes));
    }

    public function test_un_ancien_envoi_en_nombre_est_range_sans_etre_lu(): void
    {
        $lettre = Courriel::factory()->create(['ancien' => true, 'automatique' => true, 'expediteur_email' => 'newsletter@boutique.test', 'recu_le' => now()->subDays(9)]);

        app(Tri::class)->lireAnciens();

        $this->assertSame([[], []], [$this->expliques, $this->groupes]);
        $this->assertSame(CategorieCourriel::Automatique, $lettre->fresh()->categorie);
    }

    public function test_un_robot_n_est_jamais_un_client_et_un_inconnu_reste_a_confirmer(): void
    {
        Tiers::factory()->create(['raison_sociale' => 'ALPHA', 'type' => 'client', 'email' => 'compta@alpha.test']);
        $classer = fn (string $adresse, bool $auto = false): CategorieCourriel => app(Classement::class)->verifier(Courriel::factory()->make(['expediteur_email' => $adresse, 'automatique' => $auto]), CategorieCourriel::Client);

        $this->assertSame(CategorieCourriel::Client, $classer('direction@alpha.test'));
        $this->assertSame(CategorieCourriel::Automatique, $classer('no-reply-x1@mail.outil.test'));
        $this->assertSame(CategorieCourriel::Automatique, $classer('equipe@outil.test', auto: true));
        $this->assertSame(CategorieCourriel::AConfirmer, $classer('quelquun@inconnu.test'));
        // Une adresse gmail ne fait pas de tous les gmail des clients.
        Tiers::factory()->create(['type' => 'client', 'email' => 'beta@gmail.com']);
        $this->assertSame(CategorieCourriel::AConfirmer, $classer('autre@gmail.com'));
    }

    public function test_les_mails_deja_classes_sont_revus_et_la_page_compte_des_clients_pas_des_messages(): void
    {
        Tiers::factory()->create(['raison_sociale' => 'ALPHA', 'type' => 'client', 'email' => 'compta@alpha.test']);
        foreach (['awa@alpha.test', 'direction@alpha.test', 'no-reply-1@outil.test', 'no-reply-2@outil.test'] as $adresse) {
            Courriel::factory()->create(['expediteur_email' => $adresse, 'categorie' => 'client', 'suivi' => 'a_traiter', 'analyse_le' => now()]);
        }
        $this->boite([]);

        $this->relever();

        $this->assertSame(2, Courriel::query()->where('categorie', 'client')->count());
        $this->assertSame(2, Courriel::query()->where('categorie', 'automatique')->count());
        $this->actingAs($this->proprietaire())->get(route('courriels.index', ['categorie' => 'client']))->assertOk()->assertSeeInOrder(['2 messages', 'de 1 client']);
    }

    public function test_une_correction_vaut_pour_les_messages_passes_et_a_venir(): void
    {
        $a = Courriel::factory()->aTraiter()->create(['expediteur_email' => 'no-reply-1@outil.test', 'categorie' => 'partenaire']);
        $b = Courriel::factory()->aTraiter()->create(['expediteur_email' => 'no-reply-2@mail.outil.test', 'categorie' => 'partenaire']);
        $c = Courriel::factory()->create(['expediteur_email' => 'paul@inconnu.test', 'categorie' => 'a_confirmer', 'analyse_le' => now()]);

        $this->actingAs($this->proprietaire());
        $this->post(route('courriels.suivi', $a), ['action' => 'classer', 'categorie' => 'automatique'])->assertSessionHas('succes');
        $this->post(route('courriels.suivi', $c), ['action' => 'classer', 'categorie' => 'client'])->assertSessionHas('succes');

        $this->assertSame(CategorieCourriel::Automatique, $b->fresh()->categorie);
        $this->assertEqualsCanonicalizing(['@outil.test', '@inconnu.test'], RegleCourriel::query()->pluck('cible')->all());
        $this->assertSame(CategorieCourriel::Client, app(Classement::class)->verifier(Courriel::factory()->make(['expediteur_email' => 'marie@inconnu.test']), CategorieCourriel::Partenaire));
    }

    public function test_corriger_un_collegue_ne_classe_pas_tout_le_cabinet(): void
    {
        BoiteMailConfig::query()->create(['libelle' => 'Cabinet', 'fournisseur' => 'autre', 'serveur' => 'mail.cabinet.test', 'port' => 993, 'identifiant' => 'direction@cabinet.test', 'mot_de_passe' => 'x', 'dossier' => 'INBOX', 'actif' => true]);
        $sarah = Courriel::factory()->create(['expediteur_email' => 'sarah@cabinet.test', 'categorie' => 'equipe']);
        $paul = Courriel::factory()->create(['expediteur_email' => 'paul@cabinet.test', 'categorie' => 'equipe']);

        app(Classement::class)->corriger($sarah, CategorieCourriel::Client);

        $this->assertSame(CategorieCourriel::Equipe, $paul->fresh()->categorie);
    }
}

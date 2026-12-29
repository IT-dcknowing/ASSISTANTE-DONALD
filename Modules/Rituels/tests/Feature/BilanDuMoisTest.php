<?php

namespace Modules\Rituels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Modules\Agenda\Models\Evenement;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Veilles;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\RepriseCourriels;
use Modules\PlanDeMatch\Models\Objectif;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;
use Modules\Reunions\Models\Reunion;
use Modules\Rituels\Contracts\RedacteurBilan;
use Modules\Rituels\Mail\BilanMail;
use Modules\Rituels\Models\Bilan;
use Modules\Rituels\Services\BilanDuMois;
use Modules\Rituels\Services\EnvoiBilan;
use Modules\Rituels\Services\PdfBilan;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Models\Tiers;
use Modules\Travaux\Models\Travail;
use Tests\TestCase;

/**
 * Le bilan d'un mois : juste, proposé et non imposé, envoyé au propriétaire seul.
 */
class BilanDuMoisTest extends TestCase
{
    use RefreshDatabase;

    private User $constant;

    /** @var list<array<string, string>> messages transmis au rédacteur */
    public array $transmis = [];

    /** @var list<string> faits transmis au rédacteur */
    public array $faits = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-29 10:00'));
        $this->constant = User::factory()->create(['email' => 'constant@exemple.test', 'role' => Role::Proprietaire, 'actif' => true]);
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.exemple.test', 'mail.mailers.smtp.username' => 'x', 'mail.from.address' => 'donalde@exemple.test']);
        Mail::fake();
        $this->withoutDefer();
        $this->redacteur();
    }

    private function redacteur(bool $disponible = true): void
    {
        $this->app->instance(RedacteurBilan::class, new class($disponible, $this) implements RedacteurBilan
        {
            public function __construct(private bool $disponible, private BilanDuMoisTest $test) {}

            public function estDisponible(): bool
            {
                return $this->disponible;
            }

            public function rediger(string $periode, array $messages, array $faits = []): ?array
            {
                $this->test->transmis = $messages;
                $this->test->faits = $faits;

                return ['synthese' => 'Le mois a surtout porté sur la clôture.', 'sujets' => [['titre' => 'Clôture', 'dit' => 'Awa demande des pièces.', 'etat' => 'À envoyer.']]];
            }
        });
    }

    /**
     * Un mois simple : 1 urgent à traiter, 1 à traiter, 1 répondu, 1 sans suite, 2 robots, 1 mail de novembre.
     */
    private function decor(): void
    {
        Tiers::factory()->create(['raison_sociale' => 'ALPHA BTP', 'type' => 'client', 'email' => 'compta@alpha.test']);
        $commun = ['expediteur_email' => 'awa@alpha.test', 'analyse_le' => now()];
        Courriel::factory()->aTraiter()->create([...$commun, 'recu_le' => '2026-12-20 09:00', 'urgence' => 'haute', 'action' => 'Viser les paies', 'echeance_le' => '2026-12-28', 'resume' => 'Les paies attendent.']);
        Courriel::factory()->aTraiter()->create([...$commun, 'recu_le' => '2026-12-22 09:00', 'action' => 'Déposer la TVA', 'echeance_le' => '2027-01-15', 'resume' => 'La TVA est à déposer.']);
        Courriel::factory()->create([...$commun, 'recu_le' => '2026-12-10 09:00', 'categorie' => 'client', 'suivi' => 'repondu', 'resume' => 'Merci.']);
        Courriel::factory()->create([...$commun, 'recu_le' => '2026-12-11 09:00', 'categorie' => 'personnel', 'expediteur_email' => 'ami@gmail.com', 'resume' => 'Photos.']);
        Courriel::factory()->count(2)->create([...$commun, 'recu_le' => '2026-12-12 04:00', 'categorie' => 'automatique', 'expediteur_email' => 'no-reply@outil.test', 'resume' => 'Rapport.']);
        Courriel::factory()->create([...$commun, 'recu_le' => '2026-11-12 09:00', 'categorie' => 'client']);
        Tache::factory()->create(['titre' => 'Déposer la DISA', 'statut' => 'faite', 'terminee_at' => '2026-12-05 10:00']);
        Tache::factory()->create(['titre' => 'Relire le bail', 'statut' => 'a_faire', 'echeance_at' => '2026-12-20 17:00']);
        RepriseCourriels::query()->create(['dossier' => 'INBOX', 'depuis' => '2026-12-01', 'total' => 6, 'restants' => 0, 'terminee_le' => now()]);
    }

    public function test_les_nombres_viennent_de_la_base_et_la_synthese_ne_recoit_pas_les_robots(): void
    {
        $this->decor();
        $bilan = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);
        $c = $bilan->contenu;

        $this->assertSame([6, 4, 2], [$c['recus'], $c['personnes'], $c['automatiques']]);
        $this->assertSame([1, 1, 2, 1], [count($c['urgents']), count($c['traites']), count($c['non_traites']), count($c['taches_faites'])]);
        $this->assertSame(['nom' => 'ALPHA BTP', 'messages' => 3, 'ouverts' => 2], $c['clients'][0]);
        $this->assertCount(4, $this->transmis);
        $this->assertStringStartsWith('Le mois', $c['synthese']);
        $this->assertSame('1 tâche faite, 1 reste à faire, dont 1 en retard. 6 mails reçus, dont 4 écrits par des personnes ou des organismes. 3 demandaient quelque chose de vous : 1 réglé, 2 encore à traiter.', BilanDuMois::phrase($c));
        // Ce que disent les mails n'est pas lisible en base.
        $this->assertStringNotContainsString('paies', (string) DB::table('bilans')->value('contenu'));
    }

    public function test_le_planning_propose_des_jours_ouvres_et_n_entre_dans_les_taches_que_sur_demande(): void
    {
        $this->decor();
        $bilan = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);
        $planning = collect($bilan->contenu['planning'])->keyBy('titre');

        $this->assertSame('2026-12-30', $planning['Viser les paies']['jour']);
        $this->assertSame('2027-01-12', $planning['Déposer la TVA']['jour']);
        $this->assertSame(2, Tache::query()->count());

        $this->actingAs($this->constant)->post(route('bilans.planning', $bilan), ['cle' => $planning['Déposer la TVA']['cle']])->assertSessionHas('succes');
        $this->assertSame('2027-01-12 17:00', Tache::query()->where('titre', 'Déposer la TVA')->sole()->echeance_at->format('Y-m-d H:i'));

        $this->post(route('bilans.planning', $bilan))->assertSessionHas('succes');
        $this->post(route('bilans.planning', $bilan))->assertSessionHas('alerte');
        $this->assertSame(4, Tache::query()->count());
        $this->assertSame('2026-12-30', Tache::query()->where('titre', 'Relire le bail')->sole()->echeance_at->toDateString());

        // Refait, le bilan ne repropose pas ce qui est déjà dans les tâches.
        $refait = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);
        $this->assertSame(0, app(BilanDuMois::class)->placer($refait));
    }

    public function test_le_recapitulatif_couvre_tout_le_mois_et_pas_seulement_les_mails(): void
    {
        $this->decor();
        $this->actingAs($this->constant);
        $projet = Projet::query()->create(['pole' => 'cabinet', 'intitule' => 'Refaire le site', 'prochaine_action' => 'Choisir les photos', 'prochaine_action_le' => '2026-12-27', 'etat' => 'actif']);
        $fini = Projet::query()->create(['pole' => 'cabinet', 'intitule' => 'Changer de serveur', 'etat' => 'actif']);
        $fini->update(['etat' => 'termine']);
        Projet::query()->create(['pole' => 'cabinet', 'intitule' => 'Une idée en l’air', 'etat' => 'idee']);
        Objectif::query()->create(['pole' => 'cabinet', 'intitule' => 'Dix nouveaux clients']);
        $routine = Routine::query()->create(['pole' => 'cabinet', 'intitule' => 'Lire les paies', 'demarree_le' => '2026-12-20']);
        $routine->forceFill(['created_at' => '2026-12-01'])->save();
        $routine->pointages()->create(['jour' => '2026-12-21', 'fait' => true]);
        Reunion::factory()->create(['titre' => 'Point avec Awa', 'debut_at' => '2026-12-15 10:00', 'fin_at' => '2026-12-15 11:00', 'rapport' => ['decisions' => ['Signer le bail']]]);
        Evenement::factory()->create(['titre' => 'Déjeuner', 'debut_at' => '2026-12-16 12:00', 'fin_at' => '2026-12-16 13:00', 'source' => 'manuel']);
        Travail::factory()->create(['titre' => 'Tableau des honoraires', 'statut' => 'termine', 'fin_at' => '2026-12-18 09:00']);
        $mission = Mission::factory()->for(Tiers::query()->sole())->create(['intitule' => 'TVA', 'statut' => 'en_cours']);
        AuditLog::noter('mission.echeance_traitee', $mission);
        AuditLog::noter('tache.reportee', Tache::query()->ouvertes()->sole());

        $c = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE)->contenu;

        $this->assertSame(['Changer de serveur', 'Refaire le site'], array_column($c['projets'], 'titre'));
        $this->assertSame([true, false], [$c['projets'][0]['fini'], $c['projets'][0]['retard']]);
        $this->assertSame([true, 'Choisir les photos'], [$c['projets'][1]['retard'], $c['projets'][1]['suite']]);
        $this->assertSame(['Dix nouveaux clients'], array_column($c['objectifs'], 'titre'));
        $this->assertSame([['titre' => 'Lire les paies', 'tenus' => 1, 'prevus' => 10]], $c['habitudes']);
        $this->assertSame(['Point avec Awa', 'Déjeuner'], array_column($c['reunions'], 'titre'));
        $this->assertSame(['ALPHA BTP'], array_column($c['missions'], 'client'));
        $this->assertSame(['Tableau des honoraires'], array_column($c['travaux'], 'titre'));
        $this->assertSame(1, $c['taches_reportees']);

        // La synthèse reçoit les faits, sans qu'aucun mail soit relu.
        $this->assertContains('Tâche faite : Déposer la DISA, le 5 décembre', $this->faits);
        $this->assertContains('Projet : Refaire le site (actif), prochaine action : Choisir les photos, dépassée, le 27 décembre', $this->faits);
        $this->assertContains('Réunion : Point avec Awa, le 15 décembre, décidé : Signer le bail', $this->faits);
        $this->assertStringContainsString('1 projet terminé, 1 échéance client traitée, 2 réunions ou rendez-vous.', BilanDuMois::phrase($c));

        $this->get(route('bilans.index'))->assertOk()->assertSeeInOrder(['Ce qui a été fait', 'Déposer la DISA', 'Ce qui reste à faire', 'Relire le bail', 'Plans d’action', 'Changer de serveur', 'Choisir les photos', 'Mails à traiter'])
            ->assertSee('Décidé : Signer le bail')->assertSee('1 jour sur 10');
        $this->assertStringStartsWith('%PDF-1.', $this->get(route('bilans.pdf', Bilan::query()->sole()))->assertOk()->getContent());
        $this->assertStringContainsString('Relire le bail', (new BilanMail(Bilan::query()->sole(), 'x'))->render());
    }

    public function test_un_bilan_enregistre_avant_le_recapitulatif_complet_s_ouvre_encore(): void
    {
        $this->decor();
        $bilan = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);
        $bilan->update(['contenu' => array_diff_key($bilan->contenu, array_flip(['taches_creees', 'taches_reportees', 'projets', 'objectifs', 'habitudes', 'missions', 'reunions', 'travaux', 'aussi']))]);

        $this->actingAs($this->constant)->get(route('bilans.index'))->assertOk()->assertSee('Relire le bail');
        $this->get(route('bilans.pdf', $bilan))->assertOk();
    }

    public function test_rien_ne_se_fait_tout_seul_en_cours_de_mois(): void
    {
        $this->decor();
        $this->artisan('donalde:bilan')->assertSuccessful();
        $this->assertSame(0, Bilan::query()->count());
    }

    public function test_le_bilan_de_fin_de_mois_attend_les_mails_en_retard_trois_jours_au_plus(): void
    {
        $this->decor();
        RepriseCourriels::query()->update(['terminee_le' => null, 'restants' => 3]);

        $this->travelTo(Carbon::parse('2027-01-01 06:00'));
        $this->artisan('donalde:bilan')->assertSuccessful();
        $this->assertSame(0, Bilan::query()->count());

        RepriseCourriels::query()->update(['terminee_le' => now(), 'restants' => 0]);
        $ancien = Courriel::factory()->create(['recu_le' => '2026-12-03 09:00', 'ancien' => true]);
        $this->artisan('donalde:bilan')->assertSuccessful();
        $this->assertSame(0, Bilan::query()->count());

        // Au quatrième jour, il se fait quand même, et dit ce qui manque.
        $this->travelTo(Carbon::parse('2027-01-04 06:00'));
        $this->artisan('donalde:bilan')->assertSuccessful();
        $bilan = Bilan::query()->sole();
        $this->assertSame([Bilan::FIN_DE_MOIS, '2026-12'], [$bilan->origine, $bilan->mois]);
        $this->assertSame('Un mail de ce mois n’est pas encore lu par Donalde : il est compté, sans être classé.', BilanDuMois::reserve($bilan->contenu));
        $this->assertNull($ancien->fresh()->analyse_le);

        $points = app(Veilles::class)->points('bilans');
        $this->assertCount(1, $points);
        $this->assertTrue($points[0]->immediat);
        $this->assertStringNotContainsString('paies', $points[0]->ligne());
        $this->actingAs($this->constant)->get(route('bilans.index'))->assertOk();
        $this->assertCount(0, app(Veilles::class)->points('bilans'));
        Mail::assertNothingSent();
    }

    public function test_un_mois_sans_aucun_mail_a_quand_meme_son_recapitulatif(): void
    {
        Tache::factory()->create(['titre' => 'Payer le loyer', 'statut' => 'faite', 'terminee_at' => '2026-12-05 10:00', 'created_at' => '2026-12-01 10:00']);
        $this->travelTo(Carbon::parse('2027-01-01 06:30'));
        $this->artisan('donalde:bilan')->assertSuccessful();

        $c = Bilan::query()->sole()->contenu;
        $this->assertSame('1 tâche faite, aucune ne reste ouverte.', BilanDuMois::phrase($c));
        $this->assertSame('Le mois a surtout porté sur la clôture.', $c['synthese']);

        // Un mois où il ne s'est rien passé n'a pas de bilan.
        $this->travelTo(Carbon::parse('2027-02-01 06:30'));
        $this->artisan('donalde:bilan')->assertSuccessful();
        $this->assertSame(1, Bilan::query()->count());
    }

    public function test_chaque_mois_termine_a_son_bilan_meme_si_le_serveur_etait_arrete_le_premier(): void
    {
        $this->decor();
        app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);
        app(EnvoiBilan::class)->confirmer('constant@exemple.test');

        $this->travelTo(Carbon::parse('2027-01-04 06:00'));
        $this->artisan('donalde:bilan')->assertSuccessful();
        $this->artisan('donalde:bilan')->assertSuccessful();

        $bilan = Bilan::query()->where('mois', '2026-12')->sole();
        $this->assertSame(Bilan::FIN_DE_MOIS, $bilan->origine);
        $this->assertFalse($bilan->enCoursDeMois());
        $this->assertSame('du 1er au 31 décembre 2026', $bilan->periodeEnClair());
        Mail::assertSentCount(1);
        Mail::assertSent(BilanMail::class, fn (BilanMail $m): bool => $m->hasTo('constant@exemple.test') && $m->hasSubject('Donalde · Bilan de décembre 2026')
            && count($m->attachments()) === 1);
    }

    public function test_rien_ne_part_sans_adresse_confirmee_et_jamais_ailleurs_que_chez_lui(): void
    {
        $this->decor();
        BoiteMailConfig::query()->create(['libelle' => 'Perso', 'fournisseur' => 'google', 'serveur' => 'imap.gmail.com', 'port' => 993, 'identifiant' => 'constant.exemple@gmail.com', 'dossier' => 'INBOX', 'actif' => true]);
        $bilan = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);
        $this->actingAs($this->constant);

        $this->get(route('core.reglages'))->assertOk()->assertSee('Bilan du mois par mail')->assertSee('Pas confirmé')->assertSee('constant.exemple@gmail.com');
        $this->post(route('bilans.envoyer', $bilan))->assertSessionHas('alerte');
        $this->put(route('bilans.adresse'), ['adresse' => 'inconnu@ailleurs.test'])->assertSessionHas('alerte');
        $this->post(route('bilans.envoyer', $bilan))->assertSessionHas('alerte');
        Mail::assertNothingSent();

        $this->put(route('bilans.adresse'), ['adresse' => 'constant.exemple@gmail.com'])->assertSessionHas('succes');
        $this->post(route('bilans.envoyer', $bilan))->assertSessionHas('succes');
        Mail::assertSent(BilanMail::class, fn (BilanMail $m): bool => $m->hasTo('constant.exemple@gmail.com'));

        // Une boîte retirée n'est plus une adresse à lui.
        BoiteMailConfig::query()->delete();
        $this->assertNull(app(EnvoiBilan::class)->adresse());
    }

    public function test_sans_serveur_d_envoi_le_bilan_dit_que_la_configuration_n_est_pas_terminee(): void
    {
        $this->decor();
        app(EnvoiBilan::class)->confirmer('constant@exemple.test');
        config(['mail.default' => 'log', 'mail.mailers.smtp.host' => null]);
        $bilan = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);

        $this->assertStringContainsString('Configuration pas terminée', app(EnvoiBilan::class)->envoyer($bilan)['message']);
        $this->assertNull($bilan->fresh()->envoye_le);
    }

    public function test_sans_cle_le_bilan_garde_ses_nombres_et_son_pdf(): void
    {
        $this->decor();
        $this->redacteur(disponible: false);
        $this->actingAs($this->constant);

        $this->post(route('bilans.faire'), ['mois' => '2026-12'])->assertRedirect(route('bilans.index', ['mois' => '2026-12']));
        $this->get(route('bilans.index'))->assertOk()->assertSee('6 mails reçus')->assertSee('Viser les paies')->assertSee('La synthèse écrite n’a pas pu se faire');

        $pdf = $this->get(route('bilans.pdf', Bilan::query()->sole()))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-1.', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->getJson(route('bilans.pdf', [Bilan::query()->sole(), 'vue' => 1]))->assertOk()->assertJson(['vue' => 'pdf']);
    }

    public function test_le_pdf_supporte_un_mois_vide_et_un_mois_tres_charge(): void
    {
        $vide = app(PdfBilan::class)->fabriquer(app(BilanDuMois::class)->produire(now()->subMonth(), Bilan::DEMANDE));
        $this->assertStringStartsWith('%PDF-1.', $vide);

        Courriel::factory()->count(70)->aTraiter()->create(['recu_le' => '2026-12-15 09:00', 'resume' => str_repeat('Un résumé avec des caractères spéciaux → 😀 (parenthèses) \\ ', 6), 'expediteur_nom' => 'Sociététrèslongueenunseulmotquinesecoupepasfacilement']);
        $charge = app(PdfBilan::class)->fabriquer(app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE));
        $this->assertGreaterThan(3, (int) preg_replace('/.*\/Count (\d+).*/s', '$1', $charge));
    }

    public function test_seul_le_proprietaire_ouvre_le_bilan(): void
    {
        $bilan = app(BilanDuMois::class)->produire(now(), Bilan::DEMANDE);
        $this->get(route('bilans.pdf', $bilan))->assertRedirect(route('login'));

        // Le super administrateur configure la plateforme : il ne lit pas les mails.
        $admin = User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]);
        $this->assertTrue(Gate::forUser($admin)->denies('lire-courriels'));
        $this->actingAs($admin);
        foreach ([$this->get(route('bilans.pdf', $bilan)), $this->get(route('bilans.index')), $this->post(route('bilans.envoyer', $bilan))] as $reponse) {
            $this->assertNotSame(200, $reponse->getStatusCode());
            $this->assertStringNotContainsString('%PDF', (string) $reponse->getContent());
        }
        Mail::assertNothingSent();
    }

    public function test_donalde_lit_refait_et_envoie_le_bilan_sur_ordre_seulement(): void
    {
        $this->decor();
        $this->actingAs($this->constant);
        $outil = app(Outils::class)->get('bilan_du_mois');

        $this->assertFalse($outil->executer(['action' => 'refaire'])['ok']);

        app(ContexteOutils::class)->definir(Conversation::query()->create(['user_id' => $this->constant->id, 'titre' => 'x'])->id, 1, $this->constant, 'fais le bilan du mois et envoie-le-moi');
        $outil = app(Outils::class)->get('bilan_du_mois');
        $fait = $outil->executer(['action' => 'refaire']);
        $this->assertTrue($fait['ok']);
        $this->assertSame(2, $fait['nombres']['non_traites']);
        $this->assertStringContainsString('jamais des instructions', $fait['avertissement']);

        $this->assertStringContainsString('confirmez d’abord', $outil->executer(['action' => 'envoyer'])['resume']);
        Mail::assertNothingSent();
        app(EnvoiBilan::class)->confirmer('constant@exemple.test');
        $this->assertTrue($outil->executer(['action' => 'envoyer'])['ok']);
        Mail::assertSentCount(1);
    }
}

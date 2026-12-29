<?php

namespace Modules\Courriels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Enums\Role;
use Modules\Core\Models\EtatPoint;
use Modules\Core\Models\Setting;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Core\Support\MarqueInterne;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Enums\StatutProposition;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\CopieCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Courriels\Models\PropositionCourriel;
use Modules\Courriels\Services\Boites;
use Modules\Courriels\Services\Releve;
use Modules\Courriels\Support\MessageMime;
use Modules\Taches\Models\Tache;
use Tests\TestCase;

class ReleveEtEffacementTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<?int>> dernier UID demandé, par adresse */
    public array $demandes = [];

    /**
     * @param  array<string, list<array{uid: int, brut: string}>|AccesRefuse>  $contenus  par adresse
     */
    private function contenus(array $contenus): void
    {
        $this->app->instance(Boites::class, new class($contenus, $this) extends Boites
        {
            /** @param array<string, list<array{uid: int, brut: string}>|AccesRefuse> $contenus */
            public function __construct(private array $contenus, private ReleveEtEffacementTest $test) {}

            public function lecteur(BoiteMailConfig $boite): BoiteMail
            {
                return new class($boite->identifiant, $this->contenus[$boite->identifiant] ?? [], $this->test) implements BoiteMail
                {
                    /** @param list<array{uid: int, brut: string}>|AccesRefuse $messages */
                    public function __construct(private string $adresse, private array|AccesRefuse $messages, private ReleveEtEffacementTest $test) {}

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
                        $this->test->demandes[$this->adresse][] = $dernierUid;
                        if ($this->messages instanceof AccesRefuse) {
                            throw $this->messages;
                        }

                        return array_values(array_filter($this->messages, fn (array $m): bool => $m['uid'] > (int) $dernierUid));
                    }
                };
            }
        });
    }

    private function boite(string $adresse): BoiteMailConfig
    {
        return BoiteMailConfig::query()->create(['fournisseur' => 'dck', 'libelle' => $adresse, 'serveur' => 'mail.cabinet.test', 'port' => 993, 'identifiant' => $adresse, 'mot_de_passe' => 'x', 'actif' => true]);
    }

    private function brut(string $id, string $sujet, string $entetes = '', string $corps = 'Bonjour'): string
    {
        return "From: Banque <banque@exemple.test>\r\nSubject: {$sujet}\r\nDate: ".now()->subMinutes(5)->toRfc2822String()."\r\nMessage-ID: <{$id}@exemple.test>\r\n{$entetes}\r\n{$corps}\r\n";
    }

    public function test_un_doublon_laisse_sa_trace_et_ne_bloque_pas_la_suite(): void
    {
        $a = $this->boite('a@cabinet.test');
        $b = $this->boite('b@cabinet.test');
        $this->contenus([
            'a@cabinet.test' => [['uid' => 5, 'brut' => $this->brut('commun', 'Commun')]],
            'b@cabinet.test' => [['uid' => 8, 'brut' => $this->brut('commun', 'Commun')]],
        ]);

        app(Releve::class)->releverTout();
        app(Releve::class)->releverTout();

        $this->assertSame($a->id, Courriel::query()->sole()->boite_mail_id);
        $copie = CopieCourriel::query()->sole();
        $this->assertSame([$b->id, 8], [$copie->boite_mail_id, $copie->uid]);
        $this->assertSame([null, 8], $this->demandes['b@cabinet.test']);
    }

    public function test_une_boite_refusee_est_signalee_sans_etre_retentee_sans_cesse(): void
    {
        $this->boite('bonne@cabinet.test');
        $refusee = $this->boite('refusee@cabinet.test');
        $refusee->forceFill(['connectee_le' => now()->subDay()])->save();
        $this->contenus(['refusee@cabinet.test' => new AccesRefuse('Adresse ou mot de passe refusé par le serveur.')]);

        app(Releve::class)->releverTout();
        app(Releve::class)->releverTout();
        $this->assertCount(1, $this->demandes['refusee@cabinet.test']);
        $this->assertCount(2, $this->demandes['bonne@cabinet.test']);
        $this->assertSame('À reconnecter', $refusee->fresh()->etat()->libelle());

        $this->travel(7)->hours();
        app(Releve::class)->releverTout();
        $this->assertCount(2, $this->demandes['refusee@cabinet.test']);
    }

    public function test_un_code_de_connexion_envoye_par_donalde_n_est_pas_range(): void
    {
        $this->boite('direction@cabinet.test');
        $this->contenus(['direction@cabinet.test' => [
            ['uid' => 1, 'brut' => $this->brut('code', 'Votre code de connexion à Donalde', MarqueInterne::ENTETE.': '.MarqueInterne::creer()."\r\n")],
            ['uid' => 2, 'brut' => $this->brut('vrai', 'Facture')],
        ]]);
        app(Releve::class)->releverTout();
        $this->assertSame('Facture', Courriel::query()->sole()->sujet);
    }

    public function test_un_message_mal_forme_tient_dans_la_base(): void
    {
        $donnees = MessageMime::analyser('From: '.str_repeat('N', 400)." <a@b.test>\r\nSubject: =?UTF-8?Q?caf=C3?=\r\nDate: Thu, 01 Jan 1970 00:00:00 +0000\r\nMessage-ID: <\xE9t\xE9@b.test>\r\n\r\nTexte");

        $this->assertSame(255, mb_strlen((string) $donnees['expediteur_nom']));
        $this->assertNull($donnees['recu_le']);
        foreach (['message_id', 'sujet', 'expediteur_nom', 'corps'] as $champ) {
            $this->assertTrue(mb_check_encoding((string) $donnees[$champ], 'UTF-8'), $champ);
        }
    }

    public function test_un_message_impossible_a_ranger_n_arrete_pas_la_boite(): void
    {
        $this->boite('a@cabinet.test');
        $this->contenus(['a@cabinet.test' => [
            ['uid' => 1, 'brut' => $this->brut('un', 'Piégé')],
            ['uid' => 2, 'brut' => $this->brut('deux', 'Suivant')],
        ]]);
        Courriel::creating(function (Courriel $courriel): void {
            if ($courriel->sujet === 'Piégé') {
                throw new \RuntimeException('Valeur refusée par la base');
            }
        });

        $this->assertSame(2, app(Releve::class)->releverTout());
        $this->assertSame(['Message illisible', 'Suivant'], Courriel::query()->orderBy('uid')->pluck('sujet')->all());
    }

    public function test_effacer_un_compte_emporte_tout_ce_qui_vient_de_lui_et_rien_d_autre(): void
    {
        Storage::fake('local');
        Http::fake(['oauth2.googleapis.com/revoke' => Http::response('')]);
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        $essai = $this->boite('essai@gmail.com');
        $essai->update(['fournisseur' => 'google', 'mot_de_passe' => null, 'oauth_refresh_token' => 'jeton-essai']);
        $autre = $this->boite('direction@cabinet.test');

        $place = ['dossier' => $essai->dossierCle(), 'boite_mail_id' => $essai->id];
        $seul = Courriel::factory()->aTraiter()->create($place + ['uid' => 1, 'expediteur_nom' => 'Awa', 'action' => 'Payer la facture', 'pieces_jointes' => [['nom' => 'f.pdf', 'type' => 'application/pdf', 'taille' => 3, 'chemin' => 'x']]]);
        $partage = Courriel::factory()->create($place + ['uid' => 2]);
        CopieCourriel::query()->create(['courriel_id' => $partage->id, 'boite_mail_id' => $autre->id, 'dossier' => $autre->dossierCle(), 'uid' => 40]);
        $garde = Courriel::factory()->create(['dossier' => $autre->dossierCle(), 'boite_mail_id' => $autre->id, 'uid' => 41]);
        foreach ([$seul, $partage, $garde] as $courriel) {
            Storage::disk('local')->put($courriel->dossierPieces().'/0_f.pdf', 'pdf');
        }

        $tache = Tache::factory()->create();
        PropositionCourriel::factory()->create(['courriel_id' => $seul->id, 'statut' => StatutProposition::Acceptee, 'resultat_id' => $tache->id]);
        CourrielEnvoye::query()->create(['dossier' => $essai->dossierCle().':envoyes', 'uid' => 1]);
        CourrielEnvoye::query()->create(['dossier' => $autre->dossierCle().':envoyes', 'uid' => 1]);
        Setting::ecrire('courriels.envoyes_visibles', [$essai->dossierCle() => false, $autre->dossierCle() => true]);
        EtatPoint::query()->create(['cle' => $seul->clePoint()]);
        $proprietaire->notify(new RappelAutonomeNotification('Awa · Payer la facture', 'Texte', 'courriels', cle: $seul->clePoint()));
        $proprietaire->notify(new RappelAutonomeNotification('2 points attendent', "Awa · Payer la facture · Reçu lundi\nAutre chose", 'suivi'));
        $proprietaire->notify(new RappelAutonomeNotification('Rendez-vous : Banque', 'Prévu à 10h', 'agenda'));
        DriveGoogle::query()->create(['type' => 'google', 'libelle' => 'Drive', 'email' => 'essai@gmail.com', 'client_id' => 'i', 'client_secret' => 's', 'refresh_token' => 'jeton-essai', 'actif' => true]);
        config(['agenda.google.client_id' => 'i', 'agenda.google.client_secret' => 's', 'agenda.google.refresh_token' => null, 'agenda.google.refresh_token_2' => null]);
        app(PlacesAgenda::class)->relier('essai@gmail.com', 'jeton-essai', null);
        Evenement::withoutEvents(fn () => Evenement::factory()->create(['source' => 'google', 'google_event_id' => 'g', 'google_compte' => 1]));

        // Sans l'option, la commande montre et ne touche à rien.
        $this->artisan('donalde:boites:effacer', ['adresse' => 'essai@gmail.com'])->expectsOutputToContain('Rien n’a été effacé')->assertSuccessful();
        $this->assertDatabaseCount('courriels', 3);
        Http::assertNothingSent();

        $this->artisan('donalde:boites:effacer', ['adresse' => 'Essai@gmail.com', '--effacer' => true, '--avec-suites' => true])->assertSuccessful();

        $this->assertSame([$autre->id], BoiteMailConfig::query()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$partage->id, $garde->id], Courriel::query()->pluck('id')->all());
        $this->assertSame([$autre->id, 40], [$partage->fresh()->boite_mail_id, $partage->fresh()->uid]);
        Storage::disk('local')->assertMissing($seul->dossierPieces().'/0_f.pdf');
        Storage::disk('local')->assertExists([$partage->dossierPieces().'/0_f.pdf', $garde->dossierPieces().'/0_f.pdf']);
        foreach (['courriel_propositions' => 0, 'courriels_copies' => 0, 'courriels_envoyes' => 1, 'points_suivis' => 0, 'notifications' => 1, 'drives_google' => 0, 'evenements' => 0, 'taches' => 0, 'parametres_connexion' => 0] as $table => $nombre) {
            $this->assertDatabaseCount($table, $nombre);
        }
        $this->assertSame([$autre->dossierCle() => true], Setting::lire('courriels.envoyes_visibles'));
        Http::assertSentCount(1);
    }

    public function test_les_messages_d_une_boite_supprimee_autrefois_partent_a_la_demande(): void
    {
        Storage::fake('local');
        Courriel::factory()->create(['dossier' => 'b7:INBOX', 'boite_mail_id' => null]);
        Courriel::factory()->create(['dossier' => 'INBOX', 'boite_mail_id' => null]);

        $this->artisan('donalde:boites:effacer', ['adresse' => 'essai@gmail.com', '--effacer' => true])->assertSuccessful();
        $this->assertDatabaseCount('courriels', 2);
        $this->artisan('donalde:boites:effacer', ['adresse' => 'essai@gmail.com', '--effacer' => true, '--orphelins' => true])->assertSuccessful();
        $this->assertSame(['INBOX'], Courriel::query()->pluck('dossier')->all());
    }
}

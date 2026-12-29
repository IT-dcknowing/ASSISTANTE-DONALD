<?php

namespace Modules\Courriels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Administration\Services\Connexions;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Services\Suivi;
use Modules\Core\Support\Outils;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Enums\EtatBoite;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Services\Boites;
use Modules\Courriels\Services\Releve;
use Modules\Courriels\Support\ServeursMx;
use Tests\TestCase;

/**
 * Ce qui manque et par qui, l'attente de configuration, les coupures de Google
 * et leur bouton, et le tour complet d'un compte d'essai.
 */
class CoupuresEtAttenteTest extends TestCase
{
    use RefreshDatabase;

    private const TOUS = 'openid email https://mail.google.com/ https://www.googleapis.com/auth/calendar https://www.googleapis.com/auth/drive';

    /** @var list<string> adresses dont la lecture a été demandée */
    public array $lues = [];

    /** @var list<array{uid: int, brut: string}> */
    public array $messages = [];

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'agenda.google.client_id' => 'id', 'agenda.google.client_secret' => 'secret', 'agenda.google.refresh_token' => null, 'agenda.google.refresh_token_2' => null,
            'courriels.microsoft.client_id' => 'ms-id', 'courriels.microsoft.client_secret' => 'ms-secret',
        ]);
        $this->app->instance(ServeursMx::class, new class extends ServeursMx
        {
            public function lire(string $domaine): ?array
            {
                return ['mx.hebergeur.test'];
            }
        });
        $this->app->instance(Boites::class, new class($this) extends Boites
        {
            public function __construct(private CoupuresEtAttenteTest $test) {}

            public function essayer(array $config): void
            {
                isset($config['jeton']) ? ($config['jeton'])() : null;
            }

            public function lecteur(BoiteMailConfig $boite): BoiteMail
            {
                return new class($boite, $this->test) implements BoiteMail
                {
                    public function __construct(private BoiteMailConfig $boite, private CoupuresEtAttenteTest $test) {}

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
                        $this->test->lues[] = $this->boite->identifiant;
                        $config = $this->boite->versConfigImap();
                        isset($config['jeton']) ? ($config['jeton'])() : null;

                        return array_values(array_filter($this->test->messages, fn (array $m): bool => $m['uid'] > (int) $dernierUid));
                    }
                };
            }
        });
        $this->proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        $this->actingAs($this->proprietaire);
    }

    /**
     * @param  array<string, mixed>  $plus
     */
    private function boite(string $adresse, string $fournisseur = 'google', array $plus = []): BoiteMailConfig
    {
        return BoiteMailConfig::query()->create($plus + ['fournisseur' => $fournisseur, 'libelle' => $adresse, 'serveur' => $fournisseur === 'google' ? 'imap.gmail.com' : 'mail.'.substr((string) strrchr($adresse, '@'), 1), 'port' => 993, 'identifiant' => $adresse, 'actif' => false]);
    }

    /**
     * @param  array<string, mixed>|false  $jetons  faux : Google refuse l'autorisation
     */
    private function google(string $email, array|false $jetons = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/token' => $jetons === false
                ? Http::response(['error' => 'invalid_grant'], 400)
                : Http::response($jetons + ['access_token' => 'acces', 'refresh_token' => 'autorisation', 'scope' => self::TOUS, 'expires_in' => 3600]),
            'oauth2.googleapis.com/revoke' => Http::response(''),
            'www.googleapis.com/oauth2/v2/userinfo' => Http::response(['email' => $email, 'name' => 'Awa Exemple']),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['items' => [[
                'id' => 'rdv-1', 'status' => 'confirmed', 'summary' => 'Point client', 'creator' => ['self' => true], 'organizer' => ['self' => true],
                'start' => ['dateTime' => now()->addDays(3)->toRfc3339String()], 'end' => ['dateTime' => now()->addDays(3)->addHour()->toRfc3339String()],
            ]]]),
            'www.googleapis.com/calendar/v3/calendars/primary' => Http::response(['id' => $email]),
        ]);
    }

    /**
     * Suit un lien jusqu'à la page de Google, puis en revient avec un accord.
     *
     * @return array<string, string> ce qui a été demandé à Google
     */
    private function accepter(string $lien): array
    {
        $adresse = (string) $this->get($lien)->assertRedirect()->headers->get('Location');
        if (! str_starts_with($adresse, 'https://accounts.google.com/')) {
            $adresse = (string) $this->get($adresse)->headers->get('Location');
        }
        $this->assertStringStartsWith('https://accounts.google.com/', $adresse);
        parse_str((string) parse_url($adresse, PHP_URL_QUERY), $demande);
        $this->get(route('google.oauth.callback', ['state' => $demande['state'], 'code' => 'c']))->assertRedirect(route('core.mes-connexions'))->assertSessionMissing('alerte');

        return $demande;
    }

    public function test_une_adresse_qui_attend_l_equipe_technique_ne_se_dit_pas_prete(): void
    {
        config(['courriels.microsoft.client_id' => null, 'agenda.google.client_secret' => null]);
        $microsoft = $this->boite('awa@hotmail.fr', 'microsoft');
        $google = $this->boite('awa.exemple@gmail.com');

        foreach ([$microsoft, $google] as $boite) {
            $this->assertSame(EtatBoite::NonReglee, $boite->etat());
            $this->assertSame('Configuration pas terminée', $boite->etat()->libelle());
            $this->assertStringContainsString('à créer une seule fois', $boite->etatEnClair());
            $this->get(route('core.mes-connexions.reconnecter', ['compte', $boite->id]))->assertRedirect(route('core.mes-connexions'))->assertSessionHas('alerte');
        }
        $this->get(route('core.mes-connexions'))->assertOk()->assertSee('Configuration pas terminée')->assertSee('l’accès Microsoft de Donalde')
            ->assertSee('Voir les étapes')->assertSee(route('microsoft.oauth.callback'))
            ->assertDontSee('Prête')->assertDontSee('Connecter avec Google')->assertDontSee('À connecter');

        // Une fois l'application réglée, la phrase dit le geste qui reste.
        config(['courriels.microsoft.client_id' => 'ms-id']);
        $this->assertSame(EtatBoite::AConnecter, $microsoft->etat());
        $this->get(route('core.mes-connexions'))->assertSee('Il reste à cliquer sur « Connecter avec Microsoft », puis à accepter');
    }

    public function test_une_adresse_en_attente_n_a_ni_bouton_ni_lecture_ni_alerte(): void
    {
        $boite = $this->boite('direction@ailleurs.test', 'dck', ['mot_de_passe' => 'ancien', 'actif' => true, 'acces_refuse' => true, 'erreur' => 'refusé', 'connectee_le' => now()->subDays(3)]);
        $boite->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->assertNotEmpty($this->app->make(Suivi::class)->points());

        $this->artisan('donalde:boites:attente', ['adresse' => 'Direction@ailleurs.test'])->expectsOutputToContain('configuration pas terminée')->assertSuccessful();
        $boite->refresh();
        $this->assertSame([EtatBoite::EnAttente, null, false], [$boite->etat(), $boite->mot_de_passe, $boite->actif]);
        $this->assertEmpty($this->app->make(Suivi::class)->points());

        $this->get(route('core.mes-connexions'))->assertOk()->assertSee('Configuration pas terminée')->assertDontSee('Mettre le mot de passe')->assertDontSee('Changer le mot de passe');
        $this->post(route('core.mes-connexions.mot-de-passe', $boite), ['mot_de_passe' => 'p', 'serveur' => 'mail.ailleurs.test', 'port' => 993])->assertSessionHas('alerte');
        $this->assertNull($boite->fresh()->mot_de_passe);

        // Même un réglage incohérent ou une nouvelle préparation ne la réveille pas.
        $boite->forceFill(['actif' => true, 'mot_de_passe' => 'p'])->save();
        $this->app->make(Releve::class)->releverTout();
        $this->artisan('donalde:connexions')->expectsOutputToContain('nom du serveur');
        $this->artisan('donalde:boites:preparer', ['adresses' => ['direction@ailleurs.test']])->expectsOutputToContain('je n’y touche pas');
        $this->assertSame([], $this->lues);
        $this->assertTrue($boite->fresh()->en_attente);

        $this->artisan('donalde:boites:attente', ['adresse' => 'direction@ailleurs.test', '--lever' => 'https://ailleurs.test/'])->assertFailed();
        $this->artisan('donalde:boites:attente', ['adresse' => 'direction@ailleurs.test', '--lever' => 'imap.hebergeur.test'])->assertSuccessful();
        $this->assertSame(['imap.hebergeur.test', false], [$boite->fresh()->serveur, $boite->fresh()->en_attente]);

        // Le serveur est connu : Constant n'a plus qu'à taper son mot de passe, sur ce serveur-là.
        $this->get(route('core.mes-connexions'))->assertSee('Mettre le mot de passe')->assertSee('imap.hebergeur.test')->assertDontSee('Configuration pas terminée');
        $this->post(route('core.mes-connexions.mot-de-passe', $boite), ['mot_de_passe' => 'le-sien', 'serveur' => 'imap.hebergeur.test', 'port' => 993])->assertSessionHas('succes');
        $this->assertSame([EtatBoite::Connectee, 'imap.hebergeur.test', 'le-sien'], [$boite->fresh()->etat(), $boite->fresh()->serveur, $boite->fresh()->mot_de_passe]);
        $this->app->make(Releve::class)->releverTout();
        $this->assertContains('direction@ailleurs.test', $this->lues);
    }

    public function test_microsoft_va_jusqu_au_bout_une_fois_les_deux_valeurs_collees(): void
    {
        config(['courriels.microsoft.client_id' => null, 'courriels.microsoft.client_secret' => null]);
        $boite = $this->boite('awa@hotmail.fr', 'microsoft', ['serveur' => 'outlook.office365.com']);
        $admin = User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]);
        $console = fn () => $this->actingAs($admin)->withSession([ExigerConfirmationRecente::CLE => time()]);
        $console()->get(route('admin.connexions.index', ['section' => 'mail', 'sous' => 'microsoft']))->assertOk()->assertSee('Personal accounts only')->assertSee(route('microsoft.oauth.callback'));

        // « Secret ID » collé à la place de « Value » : dit tout de suite.
        $id = '11111111-2222-3333-4444-555555555555';
        $console()->put(route('admin.connexions.update', 'microsoft'), ['courriels__microsoft__client_id' => $id, 'courriels__microsoft__client_secret' => $id])->assertSessionHasErrors('courriels__microsoft__client_secret');
        $console()->put(route('admin.connexions.update', 'microsoft'), ['courriels__microsoft__client_id' => $id, 'courriels__microsoft__client_secret' => 'valeur~du~secret'])->assertSessionHasNoErrors();
        $this->app->make(Connexions::class)->appliquer();

        $this->actingAs($this->proprietaire);
        $this->get(route('core.mes-connexions'))->assertSee('Connecter avec Microsoft')->assertDontSee('Voir les étapes');
        $partir = function () use ($boite, $id): string {
            $adresse = (string) $this->get(route('microsoft.oauth.rediriger', $boite))->headers->get('Location');
            $this->assertStringStartsWith('https://login.microsoftonline.com/consumers/', $adresse);
            parse_str((string) parse_url($adresse, PHP_URL_QUERY), $demande);
            $this->assertSame([$id, route('microsoft.oauth.callback')], [$demande['client_id'], $demande['redirect_uri']]);

            return $demande['state'];
        };

        Http::preventStrayRequests();
        Http::fake(['login.microsoftonline.com/*' => Http::sequence()
            ->push(['error' => 'invalid_client', 'error_codes' => [7000215]], 401)
            ->push(['access_token' => 'acces', 'refresh_token' => 'autorisation', 'id_token' => 'x.'.rtrim(strtr(base64_encode((string) json_encode(['email' => 'awa@hotmail.fr'])), '+/', '-_'), '=').'.x', 'expires_in' => 3600])
            ->whenEmpty(Http::response(['access_token' => 'acces', 'refresh_token' => 'suivante', 'expires_in' => 3600]))]);
        $this->get(route('microsoft.oauth.callback', ['state' => $partir(), 'code' => 'c']))->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, '« Value »'));
        $this->assertSame(EtatBoite::AConnecter, $boite->fresh()->etat());

        $this->get(route('microsoft.oauth.callback', ['state' => $partir(), 'code' => 'c']))->assertSessionHas('succes');
        $this->assertSame([EtatBoite::Connectee, 'suivante'], [$boite->fresh()->etat(), $boite->fresh()->oauth_refresh_token]);
        $this->assertContains('awa@hotmail.fr', $this->lues);
    }

    public function test_l_attente_se_pose_et_se_leve_aussi_dans_la_console(): void
    {
        $boite = $this->boite('direction@ailleurs.test', 'dck');
        $marche = $this->boite('awa.exemple@gmail.com', plus: ['oauth_refresh_token' => 'x', 'actif' => true, 'connectee_le' => now()]);
        $this->post(route('courriels.boites.attente', $boite))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]));
        $this->post(route('courriels.boites.attente', $marche))->assertSessionHas('alerte');
        $this->assertFalse($marche->fresh()->en_attente);
        $this->post(route('courriels.boites.attente', $boite))->assertSessionHas('succes');
        $this->get(route('courriels.boites.index'))->assertOk()->assertSee('Configuration pas terminée')->assertSee('Enregistrer le serveur');
        $this->withSession([ExigerConfirmationRecente::CLE => time()])->get(route('admin.connexions.index', ['section' => 'mail', 'sous' => 'boites']))->assertOk()->assertSee('Enregistrer le serveur');

        // L'adresse est finalement chez Google : le propriétaire aura un bouton, pas un mot de passe.
        $this->post(route('courriels.boites.lever', $boite), ['serveur' => 'google', 'port' => 993])->assertSessionHasNoErrors()->assertSessionHas('succes');
        $this->assertSame(['google', 'imap.gmail.com', EtatBoite::AConnecter], [$boite->fresh()->fournisseur, $boite->fresh()->serveur, $boite->fresh()->etat()]);
    }

    public function test_une_coupure_de_google_donne_une_seule_alerte_dont_le_clic_ouvre_le_bon_compte(): void
    {
        $boite = $this->boite('awa.exemple@gmail.com');
        $this->boite('autre@gmail.com');
        $this->google('awa.exemple@gmail.com');
        $this->accepter(route('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $boite->id, 'retour' => 'admin']));
        $this->artisan('donald:notifications:verifier');
        $this->assertCount(0, $this->proprietaire->notifications()->get());

        // Une heure plus tard, Google refuse : l'agenda le voit d'abord, puis la boîte, puis le Drive.
        $this->travel(61)->minutes();
        $this->google('awa.exemple@gmail.com', false);
        $this->artisan('donald:agenda:lire');
        $this->artisan('donald:notifications:verifier');
        $alerte = $this->proprietaire->notifications()->sole()->data;
        $this->assertSame('Google a coupé l’accès à « awa.exemple@gmail.com »', $alerte['titre']);
        $this->assertSame(route('core.mes-connexions.reconnecter', ['compte', $boite->id]), $alerte['lien']);

        rescue(fn () => $this->app->make(Releve::class)->releverTout(), report: false);
        $this->artisan('donalde:connexions', ['--drive' => true]);
        $this->artisan('donald:notifications:verifier');
        $this->assertSame(1, $this->proprietaire->notifications()->count(), 'Trois accès coupés, une seule alerte.');
        $this->assertTrue(DriveGoogle::query()->sole()->acces_refuse);
        $this->assertStringContainsString('les mails, l’agenda, le Drive', $this->app->make(Suivi::class)->points()->sole()->detail);
        $this->get(route('core.suivi'))->assertOk()->assertSee('Reconnecter avec Google');

        $this->travel(1)->minutes();
        $this->google('awa.exemple@gmail.com', ['refresh_token' => 'nouvelle']);
        $demande = $this->accepter($alerte['lien']);
        $this->assertSame('awa.exemple@gmail.com', $demande['login_hint']);
        $this->assertSame(EtatBoite::Connectee, $boite->fresh()->etat());
        $this->assertFalse(DriveGoogle::query()->sole()->acces_refuse);
        $this->assertFalse(app(PlacesAgenda::class)->etat()[1]['refusee']);
        $this->assertEmpty($this->app->make(Suivi::class)->points());

        // L'ancienne alerte, touchée plus tard, ne redemande rien à Google.
        $this->get($alerte['lien'])->assertRedirect(route('core.mes-connexions'))->assertSessionHas('succes');

        // Une seconde coupure est de nouveau signalée.
        $this->travel(61)->minutes();
        $this->google('awa.exemple@gmail.com', false);
        rescue(fn () => $this->app->make(Releve::class)->releverTout(), report: false);
        $this->artisan('donald:notifications:verifier');
        $this->assertSame(2, $this->proprietaire->notifications()->count());
    }

    public function test_un_drive_seul_se_reconnecte_sur_le_meme_compte(): void
    {
        $drive = DriveGoogle::query()->create(['type' => 'google', 'libelle' => 'Drive', 'email' => 'awa.exemple@gmail.com', 'client_id' => 'i', 'client_secret' => 's', 'refresh_token' => 'x', 'actif' => true, 'acces_refuse' => true]);
        $lien = $this->app->make(Suivi::class)->points()->sole()->lien;
        $this->google('awa.exemple@gmail.com', ['scope' => 'openid email https://www.googleapis.com/auth/drive']);

        $this->assertSame('awa.exemple@gmail.com', $this->accepter($lien)['login_hint']);
        $this->assertSame([$drive->id, false], [DriveGoogle::query()->sole()->id, DriveGoogle::query()->sole()->acces_refuse]);
    }

    public function test_un_mot_de_passe_refuse_ouvre_la_fenetre_de_la_bonne_adresse(): void
    {
        $boite = $this->boite('direction@cabinet.test', 'dck', ['mot_de_passe' => 'x', 'actif' => true, 'acces_refuse' => true, 'erreur' => 'Refusé.', 'derniere_releve_at' => now()->subHour()]);
        $point = $this->app->make(Suivi::class)->points()->sole();
        $this->assertSame('Le mot de passe de « direction@cabinet.test » est refusé', $point->titre);
        $this->get($point->lien)->assertRedirect(route('core.mes-connexions', ['ouvrir' => $boite->id]));
        $this->get(route('core.mes-connexions', ['ouvrir' => $boite->id]))->assertOk();
    }

    public function test_une_adresse_jamais_ouverte_n_est_pas_en_panne_mais_a_finir_de_configurer(): void
    {
        $boite = $this->boite('direction@ailleurs.test', 'dck', ['mot_de_passe' => 'p', 'actif' => true]);
        $boite->forceFill(['created_at' => now()->subDays(3)])->save();
        $boites = $this->app->make(Boites::class);
        $refus = new class($boites) extends Boites
        {
            public function __construct(private Boites $vraies) {}

            public function lecteur(BoiteMailConfig $config): BoiteMail
            {
                return $this->vraies->lecteur($config);
            }

            public function essayer(array $config): void
            {
                throw new AccesRefuse('Adresse ou mot de passe refusé par le serveur.');
            }
        };
        $this->app->instance(Boites::class, $refus);

        $this->artisan('donalde:connexions')->expectsOutputToContain('Configuration pas terminée')->doesntExpectOutputToContain('NE MARCHE PAS')->assertSuccessful();
        $this->assertSame(EtatBoite::AFinir, $boite->fresh()->etat());
        $this->assertEmpty($this->app->make(Suivi::class)->points());
        $this->get(route('core.mes-connexions'))->assertOk()->assertSee('Configuration pas terminée')->assertSee('Changer le mot de passe')->assertDontSee('À reconnecter');

        // Une fois ouverte, un refus redevient une vraie coupure, signalée.
        $boite->fresh()->forceFill(['connectee_le' => now()->subDay()])->save();
        $this->assertSame(EtatBoite::AReconnecter, $boite->fresh()->etat());
        $this->assertNotEmpty($this->app->make(Suivi::class)->points());
        $this->artisan('donalde:connexions')->expectsOutputToContain('NE MARCHE PAS')->assertFailed();
    }

    public function test_dans_la_discussion_donalde_dit_ce_qui_est_coupe_et_donne_le_bouton(): void
    {
        $coupee = $this->boite('awa.exemple@gmail.com', plus: ['oauth_refresh_token' => 'x', 'actif' => true, 'acces_refuse' => true, 'erreur' => 'Google n’accepte plus l’autorisation de ce compte.']);
        $this->boite('direction@ailleurs.test', 'dck', ['en_attente' => true]);
        $outil = $this->app->make(Outils::class)->get('comptes_relies');

        $reponse = $outil->executer([]);
        $this->assertSame('1 compte(s) coupé(s), à reconnecter.', $reponse['resume']);
        $this->assertSame([['libelle' => 'Reconnecter awa.exemple@gmail.com', 'url' => route('core.mes-connexions.reconnecter', ['compte', $coupee->id])]], $reponse['boutons']);
        $this->assertSame(['À reconnecter', 'Configuration pas terminée'], array_column($reponse['comptes'], 'etat'));
        $this->assertStringNotContainsString('oauth', (string) json_encode($reponse));

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));
        $this->assertFalse($outil->executer([])['ok']);
    }

    public function test_la_fin_de_l_acces_n_est_annoncee_que_si_google_la_donne(): void
    {
        $boite = $this->boite('awa.exemple@gmail.com');
        $this->google('awa.exemple@gmail.com');
        $lien = route('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $boite->id, 'retour' => 'admin']);
        $this->accepter($lien);
        $this->assertNull($boite->fresh()->oauth_expire_le);

        $this->google('awa.exemple@gmail.com', ['refresh_token' => 'sept-jours', 'refresh_token_expires_in' => 7 * 86400]);
        $this->accepter($lien);
        $this->assertStringContainsString('n’a donné l’accès que jusqu’au', $boite->fresh()->etatEnClair());
        $this->assertEmpty($this->app->make(Suivi::class)->points());

        $this->travel(5)->days();
        $this->travel(1)->hours();
        $boite->fresh()->forceFill(['derniere_releve_at' => now()])->save();
        $this->artisan('donald:notifications:verifier');
        $alerte = $this->proprietaire->notifications()->sole()->data;
        $this->assertStringStartsWith('L’accès Google à « awa.exemple@gmail.com » s’arrête', $alerte['titre']);
        // Reconnecter avant la fin est possible, et la nouvelle autorisation, sans limite annoncée, éteint l'alerte.
        $this->google('awa.exemple@gmail.com', ['refresh_token' => 'durable']);
        $this->accepter($alerte['lien']);
        $this->assertNull($boite->fresh()->oauth_expire_le);
        $this->assertEmpty($this->app->make(Suivi::class)->points());
    }

    public function test_un_compte_d_essai_se_relie_s_efface_et_se_relie_de_nouveau_sans_rien_retrouver(): void
    {
        $brut = fn (int $n): array => ['uid' => $n, 'brut' => "From: Banque <banque@exemple.test>\r\nSubject: Message {$n}\r\nDate: ".now()->subMinutes(5)->toRfc2822String()."\r\nMessage-ID: <m{$n}@exemple.test>\r\n\r\nBonjour\r\n"];
        $this->messages = [$brut(1), $brut(2)];
        $this->google('essai.un@gmail.com');

        foreach ([1, 2] as $tour) {
            $this->artisan('donalde:boites:preparer', ['adresses' => ['essai.un@gmail.com', 'essai.deux@cabinet.test']])->assertSuccessful();
            $boites = BoiteMailConfig::query()->get()->keyBy('identifiant');
            $this->assertSame([EtatBoite::AConnecter, EtatBoite::AConnecter], [$boites['essai.un@gmail.com']->etat(), $boites['essai.deux@cabinet.test']->etat()], "Tour {$tour}");

            $this->accepter(route('core.mes-connexions.reconnecter', ['compte', $boites['essai.un@gmail.com']->id]));
            $this->post(route('core.mes-connexions.mot-de-passe', $boites['essai.deux@cabinet.test']), ['mot_de_passe' => 'p', 'serveur' => 'mail.cabinet.test', 'port' => 993])->assertSessionHas('succes');
            $this->app->make(Releve::class)->releverTout();
            $this->artisan('donald:agenda:lire');

            $this->assertSame(['Message 1', 'Message 2'], Courriel::query()->orderBy('sujet')->pluck('sujet')->all(), "Tour {$tour} : chaque message une fois.");
            $this->assertSame(1, Evenement::query()->count());
            $this->assertSame(1, DriveGoogle::query()->count());

            // Une alerte sur le compte ne doit pas non plus rester dans la cloche.
            $boites['essai.un@gmail.com']->fresh()->noterEchec('Refusé.', true);
            $this->artisan('donald:notifications:verifier');
            $this->assertSame(1, $this->proprietaire->notifications()->count());

            foreach (['essai.un@gmail.com', 'essai.deux@cabinet.test'] as $adresse) {
                $this->artisan('donalde:boites:effacer', ['adresse' => $adresse, '--effacer' => true, '--avec-suites' => true])->assertSuccessful();
            }
            foreach (['boites_mail', 'courriels', 'courriels_copies', 'courriel_propositions', 'drives_google', 'evenements', 'notifications', 'parametres_connexion'] as $table) {
                $this->assertDatabaseCount($table, 0);
            }
            $this->app->make(Releve::class)->releverTout();
            $this->artisan('donald:agenda:lire');
            $this->assertDatabaseCount('courriels', 0);
            $this->assertDatabaseCount('evenements', 0);
        }
    }
}

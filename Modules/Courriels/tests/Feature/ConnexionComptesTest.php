<?php

namespace Modules\Courriels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Administration\Models\DriveGoogle;
use Modules\Administration\Models\ParametreConnexion;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Enums\Role;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Enums\EtatBoite;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Exceptions\ServeurInjoignable;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\AccesOAuth;
use Modules\Courriels\Services\Boites;
use Modules\Courriels\Support\ServeursMx;
use RuntimeException;
use Tests\TestCase;

class ConnexionComptesTest extends TestCase
{
    use RefreshDatabase;

    private const TOUS = 'openid email https://mail.google.com/ https://www.googleapis.com/auth/calendar https://www.googleapis.com/auth/drive';

    /** @var list<array<string, mixed>> */
    public array $essais = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'agenda.google.client_id' => 'id', 'agenda.google.client_secret' => 'secret', 'agenda.google.refresh_token' => null, 'agenda.google.refresh_token_2' => null,
            'courriels.microsoft.client_id' => 'ms-id', 'courriels.microsoft.client_secret' => 'ms-secret',
        ]);
        $this->boites();
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]));
    }

    /**
     * Serveurs de messagerie simulés : par nom, ce que donne un essai de connexion (null : accepté).
     *
     * @param  array<string, ?RuntimeException>  $serveurs
     */
    private function boites(array $serveurs = []): void
    {
        $this->app->instance(Boites::class, new class($serveurs, $this) extends Boites
        {
            /** @param array<string, ?RuntimeException> $serveurs */
            public function __construct(private array $serveurs, private ConnexionComptesTest $test) {}

            public function essayer(array $config): void
            {
                $this->test->essais[] = [...$config, 'jeton' => isset($config['jeton']) ? ($config['jeton'])() : null];
                if (($panne = $this->serveurs[$config['serveur']] ?? null) !== null) {
                    throw $panne;
                }
            }

            public function lecteur(BoiteMailConfig $boite): BoiteMail
            {
                return new class implements BoiteMail
                {
                    public function estConfiguree(): bool
                    {
                        return true;
                    }

                    public function dossier(): string
                    {
                        return 'INBOX';
                    }

                    public function relever(?int $dernierUid, $depuis, int $maximum): array
                    {
                        return [];
                    }
                };
            }
        });
    }

    /**
     * @param  array<string, mixed>  $plus
     */
    private function boite(string $adresse, string $fournisseur = 'google', array $plus = []): BoiteMailConfig
    {
        return BoiteMailConfig::query()->create($plus + ['fournisseur' => $fournisseur, 'libelle' => $adresse, 'serveur' => $fournisseur === 'google' ? 'imap.gmail.com' : 'mail.'.substr(strrchr($adresse, '@'), 1), 'port' => 993, 'identifiant' => $adresse, 'actif' => false]);
    }

    private function google(string $email, string $portee = self::TOUS, string $jeton = 'autorisation'): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'acces', 'refresh_token' => $jeton, 'scope' => $portee, 'expires_in' => 3600]),
            'www.googleapis.com/oauth2/v2/userinfo' => Http::response(['email' => $email, 'name' => 'Awa Exemple']),
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['items' => []]),
            'www.googleapis.com/calendar/v3/calendars/primary' => Http::response(['id' => $email]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, string>
     */
    private function depart(string $route, array $parametres): array
    {
        parse_str((string) parse_url((string) $this->get(route($route, $parametres))->headers->get('Location'), PHP_URL_QUERY), $demande);

        return $demande;
    }

    public function test_un_clic_relie_les_mails_l_agenda_et_le_drive_du_compte_attendu(): void
    {
        $boite = $this->boite('awa.exemple@gmail.com');
        $this->google('awa.exemple@gmail.com');

        $demande = $this->depart('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $boite->id, 'retour' => 'admin']);
        $this->assertSame('awa.exemple@gmail.com', $demande['login_hint']);
        foreach (['https://mail.google.com/', 'auth/calendar', 'auth/drive'] as $acces) {
            $this->assertStringContainsString($acces, $demande['scope']);
        }

        $this->get(route('google.oauth.callback', ['state' => $demande['state'], 'code' => 'c']))
            ->assertRedirect(route('core.mes-connexions'))->assertSessionHas('succes')->assertSessionMissing('alerte');

        $boite->refresh();
        $this->assertSame(EtatBoite::Connectee, $boite->etat());
        $this->assertNotNull($boite->derniere_releve_at, 'La boîte est relevée dès la connexion.');
        $this->assertSame('autorisation', $boite->oauth_refresh_token);
        $this->assertSame('awa.exemple@gmail.com', DriveGoogle::query()->sole()->email);
        $this->assertSame('awa.exemple@gmail.com', app(PlacesAgenda::class)->etat()[1]['adresse']);
        $this->assertSame('autorisation', ParametreConnexion::query()->where('cle', 'agenda.google.refresh_token')->sole()->valeur);

        // Le même lien de retour ne sert pas deux fois.
        $this->get(route('google.oauth.callback', ['state' => $demande['state'], 'code' => 'c']))->assertSessionHas('alerte');
        $this->get(route('core.mes-connexions'))->assertOk()->assertSee('Agenda : relié')->assertSee('Drive : relié')->assertSee('Connectée');
    }

    public function test_un_autre_compte_que_celui_attendu_ne_change_rien(): void
    {
        $boite = $this->boite('awa.exemple@gmail.com');
        $this->google('autre@gmail.com');

        $demande = $this->depart('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $boite->id]);
        $this->get(route('google.oauth.callback', ['state' => $demande['state'], 'code' => 'c']))
            ->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'Vous avez choisi autre@gmail.com') && str_contains($m, 'awa.exemple@gmail.com'));

        $this->assertFalse($boite->fresh()->aUnAcces());
        $this->assertDatabaseCount('drives_google', 0);
        $this->assertDatabaseCount('parametres_connexion', 0);
    }

    public function test_deux_connexions_ouvertes_a_la_suite_ne_se_melangent_pas(): void
    {
        $premiere = $this->boite('awa@gmail.com');
        $seconde = $this->boite('koffi@gmail.com');
        $a = $this->depart('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $premiere->id]);
        $this->depart('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $seconde->id]);

        $this->google('awa@gmail.com');
        $this->get(route('google.oauth.callback', ['state' => $a['state'], 'code' => 'c']))->assertSessionHas('succes');

        $this->assertTrue($premiere->fresh()->aUnAcces());
        $this->assertFalse($seconde->fresh()->aUnAcces());
    }

    public function test_un_acces_decoche_chez_google_est_dit(): void
    {
        $boite = $this->boite('awa@gmail.com');
        $this->google('awa@gmail.com', 'openid email https://mail.google.com/');
        $demande = $this->depart('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $boite->id]);

        $this->get(route('google.oauth.callback', ['state' => $demande['state'], 'code' => 'c']))
            ->assertSessionHas('succes')
            ->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'l’agenda, le Drive') && str_contains($m, 'cochez toutes les cases'));

        $this->assertDatabaseCount('drives_google', 0);
        $this->get(route('core.mes-connexions'))->assertSee('Mails : relié')->assertSee('Agenda : non relié');
    }

    public function test_reconnecter_un_agenda_remplace_sa_place_et_un_compte_refuse_cede_la_sienne(): void
    {
        $places = app(PlacesAgenda::class);
        $this->google('awa@gmail.com');
        $this->assertSame(1, $places->relier('awa@gmail.com', 'j1', null));
        $this->assertSame(2, $places->relier('koffi@gmail.com', 'j2', null));
        $this->assertSame(1, $places->relier('Awa@gmail.com', 'j3', null));
        $this->assertSame(['j3', 'j2'], [config('agenda.google.refresh_token'), config('agenda.google.refresh_token_2')]);
        $this->assertNull($places->relier('yao@gmail.com', 'j4', null), 'Deux comptes qui marchent ne sont pas délogés.');

        $lu = Evenement::withoutEvents(fn () => Evenement::factory()->create(['source' => 'google', 'google_event_id' => 'g', 'google_compte' => 2]));
        $saisi = Evenement::withoutEvents(fn () => Evenement::factory()->create(['source' => 'manuel']));
        $saisi->updateQuietly(['google_event_id' => 'd', 'google_compte' => 2]);
        $places->noterRefus(2, true);
        $this->assertSame(2, $places->relier('yao@gmail.com', 'j4', null));
        $this->assertModelMissing($lu);
        $this->assertNull($saisi->fresh()->google_event_id, 'Un rendez-vous saisi ici reste, prêt à repartir dans le nouvel agenda.');
    }

    public function test_un_agenda_se_delie_vraiment(): void
    {
        $this->google('awa@gmail.com');
        app(PlacesAgenda::class)->relier('awa@gmail.com', 'j1', null);
        $this->get(route('core.mes-connexions'))->assertSee('Autres accès Google')->assertSee('awa@gmail.com');

        $this->post(route('core.mes-connexions.delier', ['agenda', 1]))->assertSessionHas('succes');

        $this->assertDatabaseCount('parametres_connexion', 0);
        $this->assertFalse(app(PlacesAgenda::class)->etat()[1]['occupee']);
    }

    public function test_quand_le_premier_agenda_part_le_second_prend_sa_place(): void
    {
        $this->google('awa@gmail.com');
        $places = app(PlacesAgenda::class);
        $places->relier('awa@gmail.com', 'j1', null);
        $places->relier('koffi@gmail.com', 'j2', null);
        $evenement = Evenement::withoutEvents(fn () => Evenement::factory()->create(['source' => 'google', 'google_event_id' => 'g', 'google_compte' => 2]));

        $places->delier(1, null);

        $this->assertSame(['occupee' => true, 'adresse' => 'koffi@gmail.com', 'refusee' => false], $places->etat()[1]);
        $this->assertFalse($places->etat()[2]['occupee']);
        $this->assertSame('j2', ParametreConnexion::query()->sole()->valeur);
        $this->assertSame(1, $evenement->fresh()->google_compte);
    }

    public function test_microsoft_relie_hotmail_et_garde_la_derniere_autorisation(): void
    {
        $boite = $this->boite('awa@hotmail.test', 'microsoft', ['identifiant' => 'awa@hotmail.fr', 'serveur' => 'outlook.office365.com']);
        $identite = 'x.'.rtrim(strtr(base64_encode((string) json_encode(['email' => 'Awa@hotmail.fr'])), '+/', '-_'), '=').'.y';
        Http::fake(['login.microsoftonline.com/consumers/oauth2/v2.0/token' => Http::sequence()
            ->push(['access_token' => 'a1', 'refresh_token' => 'r1', 'id_token' => $identite])
            ->push(['access_token' => 'a2', 'refresh_token' => 'r2', 'expires_in' => 3600])]);

        $reponse = $this->get(route('microsoft.oauth.rediriger', $boite));
        $this->assertStringStartsWith('https://login.microsoftonline.com/consumers/oauth2/v2.0/authorize?', (string) $reponse->headers->get('Location'));
        parse_str((string) parse_url((string) $reponse->headers->get('Location'), PHP_URL_QUERY), $demande);
        $this->assertStringContainsString('IMAP.AccessAsUser.All', $demande['scope']);

        $this->get(route('microsoft.oauth.callback', ['state' => $demande['state'], 'code' => 'c']))->assertRedirect(route('core.mes-connexions'))->assertSessionHas('succes');

        $this->assertSame('a2', $this->essais[0]['jeton']);
        $this->assertSame('r2', $boite->fresh()->oauth_refresh_token);
        $this->assertSame(EtatBoite::Connectee, $boite->fresh()->etat());
        Http::assertSent(fn (Request $r): bool => isset($r['code_verifier'])
            && rtrim(strtr(base64_encode(hash('sha256', $r['code_verifier'], true)), '+/', '-_'), '=') === $demande['code_challenge']);
    }

    public function test_un_autre_compte_microsoft_n_est_accepte_que_s_il_ouvre_la_boite(): void
    {
        $this->boites(['outlook.office365.com' => new AccesRefuse('non')]);
        $boite = $this->boite('awa@hotmail.fr', 'microsoft', ['serveur' => 'outlook.office365.com']);
        Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'a1', 'refresh_token' => 'r1', 'id_token' => 'x.'.base64_encode((string) json_encode(['email' => 'autre@outlook.com'])).'.y'])]);

        $demande = $this->depart('microsoft.oauth.rediriger', ['boite' => $boite->id]);
        $this->get(route('microsoft.oauth.callback', ['state' => $demande['state'], 'code' => 'c']))
            ->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'Vous avez choisi autre@outlook.com'));

        $this->assertFalse($boite->fresh()->aUnAcces());
    }

    public function test_le_mot_de_passe_essaie_les_serveurs_du_domaine_et_garde_celui_qui_repond(): void
    {
        $this->boites(['mail.cabinet.test' => new ServeurInjoignable('Le serveur mail.cabinet.test n’existe pas.')]);
        $boite = $this->boite('awa@cabinet.test', 'dck');

        $this->post(route('core.mes-connexions.mot-de-passe', $boite), ['mot_de_passe' => 'bon', 'serveur' => 'mail.cabinet.test', 'port' => 993])->assertSessionHas('succes');

        $boite->refresh();
        $this->assertSame(['cabinet.test', 'bon', true], [$boite->serveur, $boite->mot_de_passe, $boite->actif]);
        $this->assertSame(['mail.cabinet.test', 'cabinet.test'], array_column($this->essais, 'serveur'));
    }

    public function test_un_mot_de_passe_refuse_n_est_ni_garde_ni_essaye_ailleurs(): void
    {
        $this->boites(['mail.cabinet.test' => new AccesRefuse('Adresse ou mot de passe refusé par le serveur.')]);
        $boite = $this->boite('awa@cabinet.test', 'dck', ['mot_de_passe' => 'ancien', 'actif' => true, 'derniere_releve_at' => now()]);

        $this->post(route('core.mes-connexions.mot-de-passe', $boite), ['mot_de_passe' => 'faux', 'serveur' => 'mail.cabinet.test', 'port' => 993])
            ->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'mot de passe refusé'));

        $this->assertSame('ancien', $boite->fresh()->mot_de_passe);
        $this->assertCount(1, $this->essais);
    }

    public function test_un_serveur_choisi_a_la_main_est_le_seul_essaye(): void
    {
        $this->boites(['web1.hebergeur.test' => new ServeurInjoignable('Le serveur web1.hebergeur.test n’existe pas.')]);
        $boite = $this->boite('awa@cabinet.test', 'dck');

        $this->post(route('core.mes-connexions.mot-de-passe', $boite), ['mot_de_passe' => 'x', 'serveur' => 'web1.hebergeur.test', 'port' => 993])
            ->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'n’a pas été envoyé') && str_contains($m, 'Serveur entrant'));
        $this->assertCount(1, $this->essais);
        $this->assertFalse($boite->fresh()->aUnAcces());

        $this->post(route('core.mes-connexions.mot-de-passe', $boite), ['mot_de_passe' => 'x', 'serveur' => 'https://web1/', 'port' => 993, 'boite' => $boite->id])->assertSessionHasErrors('serveur');
    }

    public function test_une_autorisation_expiree_se_voit_et_se_repare_au_controle(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $boite = $this->boite('awa@gmail.com', plus: ['oauth_refresh_token' => 'vieux', 'actif' => true, 'derniere_releve_at' => now()->subDays(11)]);
        DriveGoogle::query()->create(['type' => 'google', 'libelle' => 'Drive', 'email' => 'awa@gmail.com', 'client_id' => 'i', 'client_secret' => 's', 'refresh_token' => 'vieux', 'actif' => true]);

        $this->artisan('donalde:connexions')->expectsOutputToContain('NE MARCHE PAS')->assertFailed();

        $this->assertSame(EtatBoite::AReconnecter, $boite->fresh()->etat());
        $this->assertTrue(DriveGoogle::query()->sole()->acces_refuse);
        $this->get(route('core.mes-connexions'))->assertSee('À reconnecter')->assertSee('Google n’accepte plus l’autorisation')->assertSee('Reconnecter avec Google')->assertDontSee('vieux');

        Http::swap(new Factory);
        $this->google('awa@gmail.com');
        $this->post(route('core.mes-connexions.verifier'))->assertSessionHas('succes');
        $this->assertSame(EtatBoite::Connectee, $boite->fresh()->etat());
    }

    public function test_une_panne_de_google_n_est_pas_un_refus(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response('', 503)]);
        $boite = $this->boite('awa@gmail.com', plus: ['oauth_refresh_token' => 'x']);

        try {
            app(AccesOAuth::class)->jeton($boite);
            $this->fail('Une erreur était attendue.');
        } catch (RuntimeException $exception) {
            $this->assertNotInstanceOf(AccesRefuse::class, $exception);
        }
    }

    public function test_deconnecter_oublie_l_acces_partout_et_garde_l_adresse(): void
    {
        $boite = $this->boite('awa@gmail.com');
        $this->google('awa@gmail.com');
        $demande = $this->depart('google.oauth.rediriger', ['cible' => 'compte', 'boite' => $boite->id]);
        $this->get(route('google.oauth.callback', ['state' => $demande['state'], 'code' => 'c']));

        $this->post(route('core.mes-connexions.delier', ['compte', $boite->id]))->assertSessionHas('succes');

        $this->assertSame(EtatBoite::AConnecter, $boite->fresh()->etat());
        $this->assertDatabaseCount('drives_google', 0);
        $this->assertFalse(app(PlacesAgenda::class)->etat()[1]['occupee']);
    }

    public function test_les_adresses_se_preparent_sans_toucher_aux_boites_reliees(): void
    {
        $this->app->instance(ServeursMx::class, new class extends ServeursMx
        {
            public function lire(string $domaine): ?array
            {
                return ['heberge.test' => ['aspmx.l.google.com'], 'cabinet.test' => ['mx.hebergeur.test']][$domaine] ?? null;
            }
        });
        $reliee = $this->boite('reliee@gmail.com', plus: ['oauth_refresh_token' => 'x', 'actif' => true, 'derniere_releve_at' => now()]);
        $egaree = $this->boite('egaree@cabinet.test', 'dck', ['serveur' => 'mail.autre-domaine.test', 'mot_de_passe' => 'p', 'actif' => true]);

        $this->artisan('donalde:boites:preparer', ['adresses' => ['reliee@gmail.com', 'egaree@cabinet.test', 'direction@cabinet.test', 'awa@heberge.test', 'awa@hotmail.fr']])
            ->expectsOutputToContain('je n’y touche pas')
            ->expectsOutputToContain('réglée sur mail.autre-domaine.test')
            ->expectsOutputToContain('mx.hebergeur.test')
            ->assertSuccessful();
        $this->artisan('donalde:boites:preparer', ['adresses' => ['direction@cabinet.test']])->assertSuccessful();

        $this->assertDatabaseCount('boites_mail', 5);
        $this->assertSame('x', $reliee->fresh()->oauth_refresh_token);
        $this->assertSame(['mail.cabinet.test', 'p'], [$egaree->fresh()->serveur, $egaree->fresh()->mot_de_passe]);
        $boites = BoiteMailConfig::query()->get()->keyBy('identifiant');
        $this->assertSame(['dck', 'google', 'microsoft'], [$boites['direction@cabinet.test']->fournisseur, $boites['awa@heberge.test']->fournisseur, $boites['awa@hotmail.fr']->fournisseur]);
        $this->assertFalse($boites['direction@cabinet.test']->actif);
        $this->assertSame('outlook.office365.com', $boites['awa@hotmail.fr']->serveur);

        $this->get(route('core.mes-connexions'))->assertOk()->assertSee('Connecter avec Microsoft')->assertSee('Mettre le mot de passe');
    }

    public function test_les_pages_demandees_par_google_sont_publiques(): void
    {
        auth()->logout();
        $this->get(route('core.presentation'))->assertOk()->assertSee(route('core.confidentialite'));
        $this->get(route('core.confidentialite'))->assertOk()->assertSee('Anthropic')->assertSee('utilisation limitée');
        $this->get(route('core.mes-connexions'))->assertRedirect(route('login'));
    }
}

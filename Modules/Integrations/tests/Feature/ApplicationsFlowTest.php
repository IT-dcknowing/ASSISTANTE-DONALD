<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Outils\AgirApplicationFlow;
use Modules\Integrations\Services\CatalogueSuite;
use Modules\Integrations\Services\LiaisonSuite;
use Modules\Integrations\Services\PointagesFlow;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SelFlow, ComptaFlow, RH Flow et GP Flow reliés par leur dossier. Le programme PHP
 * est remplacé par un script : le vrai pont demande une vraie installation.
 */
class ApplicationsFlowTest extends TestCase
{
    use RefreshDatabase;

    private const COMPTE = 'Donalde agira au nom de Compte 25 dans SelFlow. Est-ce le bon compte ? (oui ou non)';

    private const ENTREPRISE = 'Quelle entreprise est celle du propriétaire ? Son nom ou son numéro (Entrée pour aucune)';

    private string $serveur;

    private string|false $maison;

    private int $message = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->maison = getenv('HOME');
        $this->serveur = (string) realpath(sys_get_temp_dir()).'/suite-'.bin2hex(random_bytes(5));
        File::makeDirectory("{$this->serveur}/donalde", recursive: true);
        file_put_contents("{$this->serveur}/donalde/.env", "APP_KEY=abc\nSELFLOW_DOSSIER=\n");
        $this->app->useEnvironmentPath("{$this->serveur}/donalde");
        putenv("HOME={$this->serveur}");
        foreach (array_keys(app(CatalogueSuite::class)->toutes()) as $cle) {
            config(["integrations.ponts.{$cle}" => ['vue_ensemble' => (bool) config("integrations.ponts.{$cle}.vue_ensemble"), 'dossier' => null, 'compte' => 0, 'entreprise' => 0, 'droits' => 'lire,ecrire,supprimer', 'adresse' => null, 'php' => $this->php(), 'delai' => 10]]);
        }
    }

    protected function tearDown(): void
    {
        putenv($this->maison === false ? 'HOME' : "HOME={$this->maison}");
        File::deleteDirectory($this->serveur);
        parent::tearDown();
    }

    public function test_chaque_demande_du_catalogue_a_sa_fonction_et_son_droit(): void
    {
        $dossier = module_path('Integrations', 'suite/acces');
        foreach (['Refus', 'Acces', 'PointagesDuSocle', 'AccesRh', 'Selflow', 'Comptaflow', 'Rhflow', 'Gpflow'] as $classe) {
            require_once "{$dossier}/{$classe}.php";
        }

        foreach (app(CatalogueSuite::class)->toutes() as $cle => $application) {
            $this->assertIsArray(config("integrations.applications.{$cle}"));
            $this->assertStringContainsString("{$application['env']}_DOSSIER=", (string) file_get_contents(base_path('.env.example')));
            foreach ($application['routes'] as [$methode, $chemin, $droit, $fonction, $explication]) {
                $this->assertTrue(method_exists("Donalde\\Suite\\{$application['classe']}", $fonction), "{$cle} {$chemin}");
                $this->assertSame(['GET' => 'lire', 'POST' => 'ecrire', 'PUT' => 'ecrire', 'DELETE' => 'supprimer'][$methode], $droit);
                $this->assertNotSame('', $explication);
                $this->assertDoesNotMatchRegularExpression('/fne|dgi|cga|password|payroll|bank/i', $chemin);
            }
        }
    }

    public function test_une_commande_montre_les_comptes_puis_ecrit_les_reglages(): void
    {
        User::factory()->create(['role' => Role::Proprietaire, 'actif' => true, 'name' => 'KEYMAN Constant']);
        $this->application('public_html/Selflow-dev', 'https://selflow.exemple.com');
        $bon = $this->application('public_html/Selflow', 'https://selflow.exemple.com');

        $this->artisan('donalde:relier', ['application' => 'SelFlow', '--adresse' => 'https://selflow.exemple.com'])
            ->expectsOutputToContain("Dossier trouvé : {$bon}")
            ->expectsOutputToContain('Compte Constant')
            ->expectsQuestion('Le numéro du compte à relier, ou un nom de personne ou d’entreprise à chercher (Entrée pour arrêter)', '25')
            ->expectsQuestion(self::ENTREPRISE, 'ivoire')
            ->expectsOutputToContain('2. SARL IVOIRE')
            ->expectsQuestion(self::ENTREPRISE, '2')
            ->expectsConfirmation(self::COMPTE, 'yes')
            ->expectsOutputToContain('La liaison avec SelFlow marche.')
            ->assertSuccessful();

        $env = $this->env();
        $this->assertSame([$bon, '25', '2', 'lire,ecrire,supprimer', 'https://selflow.exemple.com'], [$env['SELFLOW_DOSSIER'], $env['SELFLOW_COMPTE_ID'], $env['SELFLOW_ENTREPRISE_ID'], $env['SELFLOW_DROITS'], $env['SELFLOW_ADRESSE']]);
        $this->assertSame('Constant', $this->appels()[0]['donnees']['mots'][0]);
        $this->assertSame(1, AuditLog::query()->where('action', 'flow.relie')->count());

        $this->artisan('donalde:relier', ['application' => 'selflow'])->expectsOutputToContain('Compte relié : Compte 25')->assertSuccessful();
        $this->artisan('donalde:relier')->expectsOutputToContain('SelFlow : reliée au compte de Compte 25')->expectsOutputToContain('donalde:relier comptaflow')->assertSuccessful();
    }

    public function test_sans_accord_ou_sans_bon_compte_rien_n_est_ecrit(): void
    {
        $avant = $this->contenu();
        $bon = $this->application('public_html/Selflow', 'https://selflow.exemple.com');
        $copie = $this->application('public_html/Selflow-dev', null);
        $options = ['application' => 'selflow', 'numero' => '25', '--dossier' => $bon, '--entreprise' => '2'];

        $this->artisan('donalde:relier', $options)->expectsConfirmation(self::COMPTE, 'no')->expectsOutputToContain('Rien n’a été écrit.')->assertFailed();
        $this->artisan('donalde:relier', ['numero' => '404'] + $options)->expectsOutputToContain('Rien n’a été écrit. Aucun compte')->assertFailed();
        $this->artisan('donalde:relier', ['--entreprise' => '7'] + $options)->expectsOutputToContain('ne voit pas l’entreprise n° 7')->assertFailed();
        $this->artisan('donalde:relier', ['--dossier' => $copie] + $options)->expectsConfirmation('Voulez-vous quand même relier cette copie ? (oui ou non)', 'no')->assertFailed();
        $this->artisan('donalde:relier', ['--dossier' => $this->serveur] + $options)->expectsOutputToContain('n’est pas celui de SelFlow. Il y manque : artisan')->assertFailed();
        $this->artisan('donalde:relier', ['--adresse' => 'http://selflow.exemple.com'] + $options)->assertFailed();
        $this->artisan('donalde:relier', ['application' => 'taxflow'])->expectsOutputToContain('Application inconnue')->assertFailed();
        $this->assertSame($avant, $this->contenu());
    }

    public function test_donalde_agit_seulement_dans_la_liste_et_sur_ordre(): void
    {
        $this->relie('cellflow');
        $this->assertStringContainsString('/api/donald/drafts', app(AgirApplicationFlow::class)->description());
        $this->assertStringNotContainsString('COMPTAFLOW (seules', app(AgirApplicationFlow::class)->description());

        // Agent de fond : il lit, il n'écrit pas.
        $this->assertTrue($this->agir('GET', '/api/donald/overview')['ok']);
        $this->assertFalse($this->agir('POST', '/api/donald/drafts', ['lines' => []])['ok']);

        $this->ecrit('Prépare la facture puis supprime le brouillon 3');
        $this->assertTrue($this->agir('POST', '/api/donald/drafts', ['lines' => []])['ok']);
        $avant = count($this->appels());
        foreach ([['DELETE', '/api/donald/invoices/1'], ['POST', '/api/donald/invoices/1/fne'], ['GET', '/api/users']] as [$methode, $chemin]) {
            $this->assertStringContainsString('n’existe pas pour SelFlow', $this->agir($methode, $chemin)['resume']);
        }
        $this->assertCount($avant, $this->appels());

        // L'entreprise ne doit pas bloquer une suppression.
        $this->assertTrue($this->agir('DELETE', '/api/donald/drafts/3', ['company_id' => 2])['a_valider']);
        $this->ecrit('oui');
        $this->assertTrue($this->agir('DELETE', '/api/donald/drafts/3', ['company_id' => 2])['ok']);
    }

    public function test_un_collaborateur_ne_lit_rien_par_donalde(): void
    {
        $this->relie('contaflow');
        $this->ecrit('Le bilan ?', Role::Collaborateur);
        $this->assertSame('Cette application est réservée au propriétaire.', $this->agir('GET', '/api/donald/reports', application: 'comptaflow')['resume']);
        app(ContexteOutils::class)->definir(1, 99, null, 'Le bilan ?');
        $this->assertFalse($this->agir('GET', '/api/donald/reports', application: 'comptaflow')['ok']);
        $this->assertSame([], $this->appels());
    }

    public function test_on_cherche_par_l_entreprise_et_on_voit_ou_sont_les_pointages(): void
    {
        $dossier = $this->application('public_html/rhflow-gp', 'https://gp.exemple.com', 'gpflow');
        $this->artisan('donalde:relier', ['application' => 'gpflow', '--nom' => 'DC KNOWING', '--dossier' => $dossier])
            ->expectsQuestion('Le numéro du compte à relier, ou un nom de personne ou d’entreprise à chercher (Entrée pour arrêter)', '25')
            ->expectsQuestion(self::ENTREPRISE, '')
            ->expectsConfirmation('Donalde agira au nom de Compte 25 dans GP Flow. Est-ce le bon compte ? (oui ou non)', 'yes')
            ->expectsOutputToContain('Pointages : dernier le 29/12/2026, 40 sur les 30 derniers jours.')
            ->assertSuccessful();
        $this->assertSame(['DC KNOWING'], $this->appels()[0]['donnees']['mots']);
        $this->artisan('donalde:relier', ['application' => 'gpflow'])->expectsOutputToContain('GP Flow est déjà relié.')->assertSuccessful();
    }

    public function test_la_vue_d_ensemble_ne_concerne_que_selflow(): void
    {
        foreach (['cellflow' => true, 'contaflow' => false] as $cle => $attendu) {
            $this->relie($cle);
            app(LiaisonSuite::class)->controler($cle);
            $this->assertSame($attendu, collect($this->appels())->last()['vue_ensemble']);
        }
    }

    public function test_les_pointages_viennent_de_rh_flow_quand_il_est_seul_relie(): void
    {
        $this->assertSame('gpflow', app(PointagesFlow::class)->application());
        $this->relie('rhflow');
        $this->assertSame('rhflow', app(PointagesFlow::class)->application());
        $this->relie('gpflow');
        $this->assertSame('gpflow', app(PointagesFlow::class)->application());
    }

    public function test_le_refus_de_l_application_arrive_en_clair(): void
    {
        $this->relie('cellflow', 404);
        $this->assertStringContainsString('Aucun compte n° 404', $this->agir('GET', '/api/donald/overview')['resume']);
    }

    /** @return array<string, array{string}> */
    public static function applications(): array
    {
        return ['SelFlow' => ['cellflow'], 'ComptaFlow' => ['contaflow'], 'RH Flow' => ['rhflow'], 'GP Flow' => ['gpflow']];
    }

    #[DataProvider('applications')]
    public function test_le_vrai_pont_refuse_un_faux_dossier(string $cle): void
    {
        config(["integrations.ponts.{$cle}.php" => PHP_BINARY, "integrations.ponts.{$cle}.dossier" => $this->serveur, "integrations.ponts.{$cle}.compte" => 1]);
        $resultat = app(LiaisonSuite::class)->controler($cle);

        $this->assertFalse($resultat['ok']);
        $this->assertStringContainsString('le dossier indiqué', $resultat['message']);
    }

    public function test_la_page_du_super_administrateur_dit_ce_qui_a_ete_fait(): void
    {
        $page = route('admin.applications', ['section' => 'cellflow']);
        $this->get($page)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]))->get($page)->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]))->withSession([ExigerConfirmationRecente::CLE => time()]);
        $reponse = $this->get($page)->assertOk();
        foreach (['TaskFlow', 'SelFlow', 'ComptaFlow', 'RH Flow', 'GP Flow', 'Ce qui a été fait', 'Ressources utilisées', 'Configuration pas terminée', 'php artisan donalde:relier selflow'] as $texte) {
            $reponse->assertSee($texte);
        }
        $this->post(route('admin.applications.verifier', 'cellflow'))->assertSessionHas('alerte', 'SelFlow : configuration pas terminée.');
        $this->post('/console-dck/applications-reliees/inconnue/verifier')->assertNotFound();

        $this->relie('cellflow');
        $this->get($page)->assertSee('À vérifier');
        // Ouvrir la page ne démarre aucune application.
        $this->assertSame([], $this->appels());

        $this->post(route('admin.applications.verifier', 'cellflow'))->assertRedirect($page)->assertSessionHas('succes', 'SelFlow est relié à Compte 25.');
        AuditLog::noter('flow.action', details: ['application' => 'cellflow', 'methode' => 'POST', 'chemin' => '/api/donald/drafts'], acteur: 'donalde');
        $this->get($page)->assertSee('Compte 25')->assertSee('toutes les entreprises (3)')->assertSee('Préparer une facture en brouillon')->assertDontSee($this->serveur.'/donalde');
        $this->get(route('admin.connexions.index', ['section' => 'flow', 'sous' => 'cellflow']))->assertOk()->assertSee('Compte 25')->assertSee('Voir le détail et la commande');
    }

    public function test_la_tache_planifiee_controle_ce_que_le_site_ne_peut_pas_lancer(): void
    {
        $this->relie('gpflow');
        app(LiaisonSuite::class)->controlerAttendues();
        $this->assertSame('relie', app(LiaisonSuite::class)->etat('gpflow')['etat']);
        $nombre = count($this->appels());
        app(LiaisonSuite::class)->controlerAttendues();
        $this->assertCount($nombre, $this->appels());
        Cache::put('suite.gpflow.demande', true);
        app(LiaisonSuite::class)->controlerAttendues();
        $this->assertCount($nombre + 1, $this->appels());
    }

    private function relie(string $cle, int $compte = 25): void
    {
        config(["integrations.ponts.{$cle}.dossier" => $this->serveur, "integrations.ponts.{$cle}.compte" => $compte]);
    }

    private function ecrit(string $texte, Role $role = Role::Proprietaire): void
    {
        $auteur = User::query()->where('role', $role)->first() ?? User::factory()->create(['role' => $role, 'actif' => true]);
        $precedent = $this->message === 0 ? null : $this->message;
        app(ContexteOutils::class)->definir(1, ++$this->message, $auteur, $texte, $precedent);
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function agir(string $methode, string $chemin, array $donnees = [], string $application = 'selflow'): array
    {
        return app(AgirApplicationFlow::class)->executer(['application' => $application, 'methode' => $methode, 'chemin' => $chemin, 'donnees' => $donnees]);
    }

    private function application(string $chemin, ?string $adresse, string $cle = 'cellflow'): string
    {
        $dossier = "{$this->serveur}/{$chemin}";
        foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', ...app(CatalogueSuite::class)->toutes()[$cle]['reperes']] as $fichier) {
            File::ensureDirectoryExists(dirname("{$dossier}/{$fichier}"));
            touch("{$dossier}/{$fichier}");
        }
        file_put_contents("{$dossier}/.env", 'DB_PASSWORD=secret'.($adresse === null ? '' : "\nAPP_URL={$adresse}"));

        return $dossier;
    }

    /** Faux programme PHP : le compte 404 n'existe pas, l'entreprise 2 est la seule connue. */
    private function php(): string
    {
        $script = "{$this->serveur}/php-fictif";
        if (! is_file($script)) {
            file_put_contents($script, '#!'.PHP_BINARY."\n".<<<'PHP'
                <?php
                $d = json_decode(stream_get_contents(STDIN), true);
                file_put_contents(__DIR__.'/appels', json_encode($d)."\n", FILE_APPEND);
                $corps = match (true) {
                    $d['methode'] === 'COMPTES' => ['data' => [['id' => 25, 'name' => 'Compte Constant', 'role' => 'Administrateur', 'company' => null]]],
                    $d['chemin'] === '/api/donald/me' => ['name' => 'Compte '.$d['compte'], 'role' => 'Administrateur', 'company' => $d['entreprise'] === 2 ? 'SARL IVOIRE' : null, 'companies' => 3, 'all_companies' => true, 'app_companies' => $d['vue_ensemble'] ? 12 : null, 'droits' => $d['droits']] + ($d['application'] === 'gpflow' ? ['last_attendance' => '2026-12-29', 'attendance_30_days' => 40] : []),
                    $d['chemin'] === '/api/donald/companies' => ['data' => [['id' => 2, 'name' => 'SARL IVOIRE']]],
                    default => ['data' => ['id' => 3, 'name' => 'Essai']],
                };
                echo $d['marque'].json_encode($d['compte'] === 404 ? ['code' => 404, 'corps' => ['message' => 'Aucun compte n° 404 dans SelFlow.']] : ['code' => 200, 'corps' => $corps]);
                PHP);
            chmod($script, 0755);
        }

        return $script;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function appels(): array
    {
        $fichier = "{$this->serveur}/appels";

        return is_file($fichier) ? array_map(fn (string $l): array => json_decode($l, true), file($fichier, FILE_IGNORE_NEW_LINES)) : [];
    }

    private function contenu(): string
    {
        return (string) file_get_contents("{$this->serveur}/donalde/.env");
    }

    /**
     * @return array<string, ?string>
     */
    private function env(): array
    {
        return Dotenv::parse($this->contenu());
    }
}

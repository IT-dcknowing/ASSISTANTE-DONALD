<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Integrations\Services\DossierTaskFlow;
use Modules\Integrations\Services\FichierEnv;
use Modules\Integrations\Services\LiaisonTaskFlow;
use Tests\TestCase;

class RelierTaskFlowTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTION = 'Est-ce bien le propriétaire de Donalde ? Donalde agira en son nom';

    private string $serveur;

    private string|false $maison;

    protected function setUp(): void
    {
        parent::setUp();

        $this->maison = getenv('HOME');
        $this->serveur = (string) realpath(sys_get_temp_dir()).'/serveur-'.bin2hex(random_bytes(5));
        File::makeDirectory("{$this->serveur}/donalde", recursive: true);
        file_put_contents("{$this->serveur}/donalde/.env", "APP_KEY=\"base64:abc=\"\n#TASKFLOW_DOSSIER=exemple\nTASKFLOW_COMPTE_ID=\nMAIL_PASSWORD='a b\$c'\nTASKFLOW_COMPTE_ID=9\n");
        chmod("{$this->serveur}/donalde/.env", 0640);
        $this->app->useEnvironmentPath("{$this->serveur}/donalde");
        putenv("HOME={$this->serveur}");
        config(['integrations.ponts.taskflow' => ['dossier' => null, 'compte' => 0, 'droits' => 'lire,ecrire', 'adresse' => null, 'php' => $this->php(), 'delai' => 10]]);
    }

    protected function tearDown(): void
    {
        putenv($this->maison === false ? 'HOME' : "HOME={$this->maison}");
        File::deleteDirectory($this->serveur);
        parent::tearDown();
    }

    public function test_une_commande_trouve_taskflow_montre_le_nom_puis_ecrit_les_reglages(): void
    {
        $this->taskflow('www/ancien', 'https://vieux.exemple.test');
        $bon = $this->taskflow('www/mon taskflow', 'https://tacheflux.exemple.test/');

        $this->artisan('donalde:taskflow', ['numero' => '318', '--adresse' => 'https://tacheflux.exemple.test'])
            ->expectsOutputToContain($bon)
            ->expectsOutputToContain('Le numéro 318 dans TASKFLOW est : Compte 318.')
            ->expectsConfirmation(self::QUESTION, 'yes')
            ->expectsOutputToContain('La liaison marche.')
            ->assertSuccessful();

        $env = $this->env();
        $this->assertSame([$bon, '318', 'lire,ecrire', 'https://tacheflux.exemple.test', $this->php()], [$env['TASKFLOW_DOSSIER'], $env['TASKFLOW_COMPTE_ID'], $env['TASKFLOW_DROITS'], $env['TASKFLOW_ADRESSE'], $env['TASKFLOW_PHP']]);
        // Le reste du fichier n'a pas bougé, ni ses droits, et aucune copie ne traîne.
        $this->assertSame(['base64:abc=', 'a b$c'], [$env['APP_KEY'], $env['MAIL_PASSWORD']]);
        $this->assertSame(0640, fileperms("{$this->serveur}/donalde/.env") & 0777);
        $this->assertSame(['.', '..', '.env'], scandir("{$this->serveur}/donalde"));
        $this->assertSame(1, substr_count((string) file_get_contents("{$this->serveur}/donalde/.env"), 'TASKFLOW_COMPTE_ID='));
    }

    public function test_sans_accord_ou_sans_reponse_rien_n_est_ecrit(): void
    {
        $avant = $this->contenu();
        $this->artisan('donalde:taskflow', ['numero' => '318', '--dossier' => $this->serveur])->expectsOutputToContain('n’est pas celui de TASKFLOW')->assertFailed();

        $this->taskflow('www/taskflow', 'https://tacheflux.exemple.test');
        $this->artisan('donalde:taskflow', ['numero' => '318'])->expectsConfirmation(self::QUESTION, 'no')->assertFailed();
        $this->artisan('donalde:taskflow', ['numero' => '403'])->expectsOutputToContain('Rien n’a été écrit. TASKFLOW refuse l’accès')->assertFailed();
        $this->artisan('donalde:taskflow', ['numero' => '3 18'])->assertFailed();
        $this->artisan('donalde:taskflow', ['numero' => '318', '--adresse' => 'http://tacheflux.exemple.test'])->assertFailed();
        // Une autre adresse que celle notée dans TASKFLOW : la question est posée.
        $this->artisan('donalde:taskflow', ['numero' => '318', '--adresse' => 'https://autre.exemple.test'])
            ->expectsConfirmation('Est-ce quand même le bon TASKFLOW ?', 'no')->assertFailed();

        $this->taskflow('www/taskflow2', 'https://tacheflux.exemple.test');
        $this->artisan('donalde:taskflow', ['numero' => '318', '--adresse' => 'https://tacheflux.exemple.test'])->expectsOutputToContain('Plusieurs dossiers')->assertFailed();
        $this->assertSame($avant, $this->contenu());
    }

    public function test_la_recherche_ne_descend_pas_partout(): void
    {
        $this->taskflow('a/b/c/d/e/f', 'https://loin.exemple.test');
        $this->taskflow('vendor/taskflow', 'https://ignore.exemple.test');
        $bon = $this->taskflow('public_html/taskflow', null);

        $this->assertSame([['dossier' => $bon, 'adresse' => null]], (new DossierTaskFlow)->chercher([$this->serveur]));
        $this->assertTrue(DossierTaskFlow::memeSite('https://WWW.a.test/x', 'http://a.test'));
        $this->assertFalse(DossierTaskFlow::memeSite(null, ''));
    }

    public function test_une_valeur_ne_peut_pas_ajouter_une_ligne_au_env(): void
    {
        $avant = $this->contenu();
        try {
            (new FichierEnv)->poser(['TASKFLOW_DOSSIER' => "/a\nAPP_DEBUG=true"]);
            $this->fail('Valeur acceptée');
        } catch (InvalidArgumentException) {
            $this->assertSame($avant, $this->contenu());
        }
        (new FichierEnv)->poser(['TASKFLOW_DOSSIER' => '/a "$HOME" \\b']);
        $this->assertSame('/a "$HOME" \\b', $this->env()['TASKFLOW_DOSSIER']);
    }

    public function test_la_console_montre_l_etat_reel_sans_demander_de_jeton(): void
    {
        $page = route('admin.connexions.index', ['section' => 'flow', 'sous' => 'taskflow']);
        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]))->withSession([ExigerConfirmationRecente::CLE => time()]);

        $this->get($page)->assertOk()->assertSee('Configuration pas terminée')->assertSee('Rien à remplir ici')->assertSee('Réglage avancé : TaskFlow est sur un autre serveur');

        config(['integrations.ponts.taskflow.dossier' => $this->taskflow('www/taskflow', null), 'integrations.ponts.taskflow.compte' => 318]);
        // Ouvrir la page ne démarre pas TASKFLOW.
        $this->get($page)->assertSee('À vérifier');
        $this->assertFileDoesNotExist("{$this->serveur}/appels");

        $this->post(route('integrations.taskflow.verifier'))->assertRedirect($page)->assertSessionHas('succes', 'TaskFlow est relié à Compte 318.');
        $this->get($page)->assertSee('Relié')->assertSee('Compte 318')->assertDontSee('Configuration pas terminée');

        // D'autres réglages : l'ancien résultat ne vaut plus.
        config(['integrations.ponts.taskflow.compte' => 403]);
        $this->get($page)->assertSee('À vérifier');
        app(LiaisonTaskFlow::class)->controler();
        $this->get($page)->assertSee('Configuration pas terminée')->assertSee('TASKFLOW refuse l’accès');
    }

    public function test_seul_l_administrateur_peut_verifier(): void
    {
        $this->post(route('integrations.taskflow.verifier'))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]))->post(route('integrations.taskflow.verifier'))->assertNotFound();
        $this->assertTrue(Cache::missing('taskflow.controle.demande'));
    }

    private function taskflow(string $chemin, ?string $adresse): string
    {
        $dossier = "{$this->serveur}/{$chemin}";
        foreach (['artisan', 'vendor/autoload.php', 'app/Models/Task.php', 'app/Models/UserChat.php', 'app/Models/TaskboardColumn.php'] as $fichier) {
            File::ensureDirectoryExists(dirname("{$dossier}/{$fichier}"));
            touch("{$dossier}/{$fichier}");
        }
        file_put_contents("{$dossier}/.env", 'DB_PASSWORD=secret'.($adresse === null ? '' : "\nAPP_URL={$adresse}"));

        return $dossier;
    }

    /** Faux programme PHP : répond comme le pont, le compte 403 est refusé. */
    private function php(): string
    {
        $script = "{$this->serveur}/php-fictif";
        if (! is_file($script)) {
            file_put_contents($script, '#!'.PHP_BINARY."\n".<<<'PHP'
                <?php
                $d = json_decode(stream_get_contents(STDIN), true);
                file_put_contents(__DIR__.'/appels', $d['chemin']."\n", FILE_APPEND);
                $corps = match ($d['chemin']) {
                    '/api/donald/employees' => ['data' => [['id' => $d['compte'], 'name' => 'Compte '.$d['compte'], 'active' => true, 'self' => true]]],
                    '/api/donald/capabilities' => ['droits' => $d['droits']],
                    default => ['data' => []],
                };
                echo $d['marque'].json_encode($d['compte'] === 403 ? ['code' => 403, 'corps' => ['message' => 'non']] : ['code' => 200, 'corps' => $corps]);
                PHP);
            chmod($script, 0755);
        }

        return $script;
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

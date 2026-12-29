<?php

namespace Modules\Administration\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Administration\Services\MemoireDeBase;
use RuntimeException;
use Tests\TestCase;

class MiseEnLigneTest extends TestCase
{
    use RefreshDatabase;

    private string $racine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->racine = storage_path('framework/testing/mise-en-ligne-'.getmypid());
        foreach (['bootstrap/cache', 'config', 'Modules/Essai/routes', '.git/logs'] as $dossier) {
            mkdir("{$this->racine}/{$dossier}", 0755, true);
        }
        foreach (['bootstrap/cache/config.php', 'bootstrap/cache/routes-v7.php', 'bootstrap/cache/events.php', 'config/app.php', 'Modules/Essai/routes/web.php', '.git/logs/HEAD', '.env'] as $fichier) {
            $this->dater($fichier, 1000);
        }
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->racine);
        parent::tearDown();
    }

    private function dater(string $fichier, int $heure): void
    {
        touch("{$this->racine}/{$fichier}", $heure);
        clearstatcache();
    }

    private function demarrer(): bool
    {
        $racine = $this->racine;

        return require base_path('bootstrap/cache_perime.php');
    }

    public function test_un_cache_a_jour_est_garde(): void
    {
        $this->assertFalse($this->demarrer());
        $this->assertFileExists("{$this->racine}/bootstrap/cache/routes-v7.php");
    }

    public function test_un_cache_plus_ancien_que_le_code_ou_que_le_env_est_retire(): void
    {
        foreach (['.git/logs/HEAD', 'Modules/Essai/routes/web.php', 'config/app.php', '.env'] as $change) {
            foreach (['config', 'routes-v7', 'events'] as $cache) {
                $this->dater("bootstrap/cache/{$cache}.php", 1000);
            }
            $this->dater($change, 1001);

            $this->assertTrue($this->demarrer(), $change);
            $this->assertSame([], glob("{$this->racine}/bootstrap/cache/*.php"), $change);
            $this->dater($change, 1000);
        }
        $this->assertFalse($this->demarrer());
    }

    public function test_une_configuration_d_avant_donne_la_marche_a_suivre_sans_rien_effacer(): void
    {
        config(['administration.memoire_base' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('donalde:mise-a-jour');
        app(MemoireDeBase::class)->passages();
    }
}

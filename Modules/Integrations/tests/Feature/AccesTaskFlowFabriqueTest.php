<?php

namespace Modules\Integrations\Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Ce qui se remet pour TaskFlow est fabriqué depuis le code du pont : une seule source.
 */
class AccesTaskFlowFabriqueTest extends TestCase
{
    public function test_le_script_et_la_pose_a_la_main_contiennent_les_fichiers_du_pont(): void
    {
        $source = base_path('Modules/Integrations/taskflow');
        $sortie = sys_get_temp_dir().'/fabrique-'.bin2hex(random_bytes(6));

        try {
            exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg("{$source}/outils/fabriquer.php").' '.escapeshellarg($sortie), $lignes, $code);
            $this->assertSame([], $lignes);
            $script = (string) file_get_contents("{$sortie}/installer-donalde.php");
            token_get_all($script, TOKEN_PARSE);

            foreach (['app/Http/Middleware/AccesDonalde.php', 'app/Http/Controllers/Api/DonaldeController.php', 'routes/donalde.php'] as $fichier) {
                $contenu = rtrim((string) file_get_contents("{$source}/{$fichier}"));
                $this->assertStringContainsString($contenu, $script);
                $this->assertStringContainsString($contenu, (string) file_get_contents("{$sortie}/CODE-TASKFLOW.md"));
                $this->assertFileEquals("{$source}/{$fichier}", "{$sortie}/code-taskflow/{$fichier}");
            }
        } finally {
            File::deleteDirectory($sortie);
        }
    }
}

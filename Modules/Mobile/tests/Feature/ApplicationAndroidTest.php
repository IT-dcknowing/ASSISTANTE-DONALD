<?php

namespace Modules\Mobile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Support\Totp;
use Modules\Mobile\Models\VersionApplication;
use Tests\TestCase;

class ApplicationAndroidTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function connecterSuperAdmin(): static
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => Role::SuperAdmin])->save();
        $secret = $admin->preparerDoubleAuth();
        $admin->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant()));

        return $this->actingAs($admin)->withSession([ExigerConfirmationRecente::CLE => time()]);
    }

    private function apk(string $nom = 'donalde.apk', string $contenu = "PK\x03\x04contenu-factice"): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $contenu);
    }

    public function test_sans_version_la_page_annonce_l_arrivee_prochaine(): void
    {
        $this->get(route('mobile.telecharger'))->assertOk()->assertSee('arrive bientôt');
        $this->get(route('mobile.telecharger.fichier'))->assertNotFound();
    }

    public function test_le_super_admin_publie_un_apk_telechargeable_par_lien(): void
    {
        $this->connecterSuperAdmin()->post(route('mobile.versions.store'), [
            'version' => '1.0.0',
            'code_version' => 1,
            'notes' => 'Première version.',
            'apk' => $this->apk(),
        ])->assertRedirect(route('mobile.versions.index'));

        $version = VersionApplication::courante();
        $this->assertSame(hash('sha256', "PK\x03\x04contenu-factice"), $version->sha256);

        $this->post(route('core.deconnexion'));
        $this->get(route('mobile.telecharger'))->assertOk()->assertSee('v1.0.0')->assertDontSee('Empreinte SHA-256');
        $this->get(route('mobile.telecharger.fichier'))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.android.package-archive')
            ->assertDownload('assistante-donalde-1.0.0.apk');
        $this->assertSame(1, $version->fresh()->telechargements);

        $this->getJson(route('api.v1.version', ['code_version' => 0]))->assertOk()->assertJsonPath('derniere.version', '1.0.0')->assertJsonPath('mise_a_jour', false);
    }

    public function test_un_fichier_qui_n_est_pas_un_apk_est_refuse(): void
    {
        $this->connecterSuperAdmin()->post(route('mobile.versions.store'), [
            'version' => '1.0.0', 'code_version' => 1, 'apk' => $this->apk('virus.apk', '<?php echo 1;'),
        ])->assertSessionHasErrors('apk');

        $this->post(route('mobile.versions.store'), [
            'version' => '1.0.0', 'code_version' => 1, 'apk' => $this->apk('donalde.zip'),
        ])->assertSessionHasErrors('apk');

        $this->assertSame(0, VersionApplication::query()->count());
    }

    public function test_une_version_retiree_n_est_plus_proposee_et_la_mise_a_jour_est_signalee(): void
    {
        $this->connecterSuperAdmin();
        $this->post(route('mobile.versions.store'), ['version' => '1.0.0', 'code_version' => 1, 'apk' => $this->apk()]);
        $this->post(route('mobile.versions.store'), ['version' => '1.1.0', 'code_version' => 2, 'obligatoire' => '1', 'apk' => $this->apk()]);

        $this->getJson(route('api.v1.version', ['code_version' => 1]))->assertJsonPath('mise_a_jour', true)->assertJsonPath('obligatoire', true);

        $this->post(route('mobile.versions.basculer', VersionApplication::query()->where('code_version', 2)->first()));
        $this->getJson(route('api.v1.version', ['code_version' => 1]))->assertJsonPath('derniere.version', '1.0.0')->assertJsonPath('mise_a_jour', false);
    }

    public function test_l_espace_de_depot_est_invisible_hors_super_admin(): void
    {
        $this->actingAs(User::factory()->create())->get(route('mobile.versions.index'))->assertNotFound();
        $this->post(route('mobile.versions.store'), [])->assertNotFound();
    }
}

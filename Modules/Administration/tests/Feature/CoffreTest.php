<?php

namespace Modules\Administration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Administration\Models\CleCoffre;
use Modules\Administration\Services\Coffre;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Totp;
use Tests\TestCase;

class CoffreTest extends TestCase
{
    use RefreshDatabase;

    private function connecterSuperAdmin(): static
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => Role::SuperAdmin])->save();
        $secret = $admin->preparerDoubleAuth();
        $admin->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant()));

        return $this->actingAs($admin)->withSession([ExigerConfirmationRecente::CLE => time()]);
    }

    public function test_une_cle_ajoutee_est_chiffree_jamais_reaffichee_et_lisible_par_le_code(): void
    {
        $this->connecterSuperAdmin()->post(route('admin.coffre.store'), [
            'nom' => 'partenaire_cle_api',
            'description' => 'API partenaire',
            'valeur' => 'cle-factice-0123456789-abcd',
        ])->assertRedirect(route('admin.coffre.index'));

        $brute = DB::table('coffre_cles')->where('nom', 'partenaire_cle_api')->value('valeur');
        $this->assertStringNotContainsString('cle-factice', $brute);

        $this->get(route('admin.coffre.index'))->assertOk()
            ->assertSee('partenaire_cle_api')
            ->assertSee('••••abcd')
            ->assertDontSee('cle-factice-0123456789');

        $this->assertSame('cle-factice-0123456789-abcd', app(Coffre::class)->lire('partenaire_cle_api'));
        $this->assertNull(app(Coffre::class)->lire('inconnue'));
        $this->assertTrue(AuditLog::query()->where('action', 'administration.coffre_cle_ajoutee')->exists());
    }

    public function test_un_nom_existant_remplace_la_cle_et_la_suppression_l_efface(): void
    {
        $this->connecterSuperAdmin();
        $this->post(route('admin.coffre.store'), ['nom' => 'service_x', 'valeur' => 'premiere-valeur']);
        $this->post(route('admin.coffre.store'), ['nom' => 'service_x', 'valeur' => 'seconde-valeur']);

        $this->assertSame(1, CleCoffre::query()->count());
        $this->assertSame('seconde-valeur', app(Coffre::class)->lire('service_x'));

        $this->delete(route('admin.coffre.destroy', CleCoffre::query()->firstOrFail()))->assertRedirect(route('admin.coffre.index'));
        $this->assertNull(app(Coffre::class)->lire('service_x'));
    }

    public function test_le_nom_est_controle_et_la_valeur_n_est_pas_renvoyee_en_cas_d_erreur(): void
    {
        $this->connecterSuperAdmin()->from(route('admin.coffre.index'))
            ->post(route('admin.coffre.store'), ['nom' => 'APP.KEY', 'valeur' => 'secret-a-ne-pas-renvoyer'])
            ->assertSessionHasErrors('nom');

        $this->get(route('admin.coffre.index'))->assertDontSee('secret-a-ne-pas-renvoyer');
        $this->assertSame(0, CleCoffre::query()->count());
    }

    public function test_le_coffre_est_invisible_hors_super_admin(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.coffre.index'))->assertNotFound();
        $this->post(route('admin.coffre.store'), ['nom' => 'x', 'valeur' => 'y'])->assertNotFound();
    }

    public function test_les_connecteurs_attendus_sont_au_catalogue_des_connexions(): void
    {
        $this->connecterSuperAdmin()->get(route('admin.connexions.index'))->assertOk()
            ->assertSee('SMS (Infobip)')->assertSee('Google Drive')->assertSee('Firebase');
    }
}

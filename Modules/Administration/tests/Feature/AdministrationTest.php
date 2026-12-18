<?php

namespace Modules\Administration\Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Administration\Services\Connexions;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Support\Totp;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(bool $doubleAuth = true): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => Role::SuperAdmin])->save();

        if ($doubleAuth) {
            $secret = $admin->preparerDoubleAuth();
            $admin->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant()));
        }

        return $admin;
    }

    private function confirme(): static
    {
        return $this->withSession([ExigerConfirmationRecente::CLE => time()]);
    }

    public function test_le_proprietaire_n_accede_pas_a_l_administration(): void
    {
        $this->actingAs(User::factory()->create());

        $this->confirme()->get(route('admin.index'))->assertNotFound();
    }

    public function test_l_administration_est_invisible_pour_un_visiteur(): void
    {
        $this->get(route('admin.index'))->assertNotFound();
        $this->assertStringNotContainsString('/admin', route('admin.index'));
    }

    public function test_l_administration_exige_une_confirmation_meme_sans_double_authentification(): void
    {
        $this->actingAs($this->superAdmin(doubleAuth: false));
        $this->get(route('admin.index'))->assertRedirect(route('core.confirmation'));
        $this->confirme()->get(route('admin.index'))->assertOk();

        $this->flushSession();
        $this->actingAs($this->superAdmin());
        $this->get(route('admin.index'))->assertRedirect(route('core.confirmation'));

        foreach (['admin.index', 'admin.connexions.index', 'admin.utilisateurs.index', 'admin.journal.index'] as $route) {
            $this->confirme()->get(route($route))->assertOk();
        }
    }

    public function test_une_cle_est_chiffree_jamais_reaffichee_et_appliquee(): void
    {
        $this->actingAs($this->superAdmin());

        $this->confirme()->put(route('admin.connexions.update', 'claude'), [
            'assistant__claude__cle_api' => 'sk-ant-secret-de-test-123',
        ])->assertRedirect(route('admin.connexions.index'));

        $brute = DB::table('parametres_connexion')->where('cle', 'assistant.claude.cle_api')->value('valeur');
        $this->assertNotNull($brute);
        $this->assertStringNotContainsString('sk-ant-secret', $brute);

        $connexions = new Connexions;
        $connexions->appliquer();
        $this->assertSame('sk-ant-secret-de-test-123', config('assistant.claude.cle_api'));
        $this->assertSame('base', $connexions->source('assistant.claude.cle_api'));

        $this->confirme()->get(route('admin.connexions.index'))->assertOk()->assertDontSee('sk-ant-secret-de-test-123');

        $this->confirme()->postJson(route('admin.connexions.reveler'), [
            'cle' => 'assistant.claude.cle_api',
        ])->assertOk()->assertJson(['valeur' => 'sk-ant-secret-de-test-123']);

        $this->confirme()->postJson(route('admin.connexions.reveler'), [
            'cle' => 'cle.inexistante',
        ])->assertNotFound();
    }

    public function test_une_adresse_d_application_doit_etre_en_https(): void
    {
        $this->actingAs($this->superAdmin());

        $this->confirme()->put(route('admin.connexions.update', 'taskflow'), [
            'integrations__applications__taskflow__url' => 'http://taskflow.exemple.test',
        ])->assertSessionHasErrors('integrations__applications__taskflow__url');
    }

    public function test_inviter_un_utilisateur_envoie_un_lien_sans_mot_de_passe_en_clair(): void
    {
        Notification::fake();
        $this->actingAs($this->superAdmin());

        $this->confirme()->post(route('admin.utilisateurs.store'), [
            'name' => 'Assistante',
            'email' => 'assistante@exemple.test',
            'role' => 'collaborateur',
        ])->assertSessionHas('succes');

        $invitee = User::query()->where('email', 'assistante@exemple.test')->firstOrFail();
        $this->assertSame(Role::Collaborateur, $invitee->role);
        Notification::assertSentTo($invitee, ResetPassword::class);
    }

    public function test_le_dernier_super_admin_ne_peut_pas_etre_retire(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $this->confirme()->put(route('admin.utilisateurs.update', $admin), ['role' => 'proprietaire', 'actif' => '1'])
            ->assertSessionHas('alerte');
        $this->assertTrue($admin->fresh()->estSuperAdmin());
    }

    public function test_desactiver_un_compte_le_deconnecte(): void
    {
        $this->actingAs($this->superAdmin());
        $proprietaire = User::factory()->create();

        $this->confirme()->put(route('admin.utilisateurs.update', $proprietaire), ['role' => 'proprietaire', 'actif' => '0']);

        $this->actingAs($proprietaire->fresh())->get(route('core.aujourdhui'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}

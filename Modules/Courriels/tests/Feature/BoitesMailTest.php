<?php

namespace Modules\Courriels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Courriels\Models\BoiteMailConfig;
use Tests\TestCase;

class BoitesMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_super_admin_ajoute_met_en_pause_et_supprime_une_boite(): void
    {
        $admin = User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]);
        $this->actingAs($admin);

        $this->get(route('courriels.boites.index'))->assertOk()->assertSee('Avec mot de passe')->assertSee('Hotmail');

        $this->post(route('courriels.boites.store'), $this->saisie(['mot_de_passe' => 'secret-dck']))->assertRedirect(route('courriels.boites.index'));
        $boite = BoiteMailConfig::query()->sole();
        $this->assertTrue($boite->actif);

        $this->post(route('courriels.boites.basculer', $boite))->assertRedirect();
        $this->assertFalse($boite->fresh()->actif);

        // Effacer demande de se réidentifier, puis de recopier l'adresse.
        $this->delete(route('courriels.boites.destroy', $boite), ['adresse' => $boite->identifiant])->assertRedirect(route('core.confirmation'));
        $this->withSession([ExigerConfirmationRecente::CLE => time()]);
        $this->get(route('courriels.boites.effacer', $boite))->assertOk()->assertSee('direction@cabinet.test');
        $this->delete(route('courriels.boites.destroy', $boite), ['adresse' => 'autre@cabinet.test'])->assertSessionHasErrors('adresse');
        $this->assertDatabaseCount('boites_mail', 1);
        $this->delete(route('courriels.boites.destroy', $boite), ['adresse' => 'Direction@cabinet.test '])->assertRedirect(route('courriels.boites.index'));
        $this->assertDatabaseCount('boites_mail', 0);
    }

    public function test_une_boite_sans_mot_de_passe_est_seulement_preparee(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]));

        $this->post(route('courriels.boites.store'), $this->saisie())->assertSessionHas('succes');
        $boite = BoiteMailConfig::query()->sole();
        $this->assertFalse($boite->actif);
        $this->assertSame('À connecter', $boite->etat()->libelle());

        $this->post(route('courriels.boites.basculer', $boite))->assertSessionHas('alerte');
        $this->assertFalse($boite->fresh()->actif);
        $this->post(route('courriels.boites.store'), $this->saisie(['identifiant' => 'DIRECTION@cabinet.test']))->assertSessionHas('alerte');
        $this->assertDatabaseCount('boites_mail', 1);
    }

    /**
     * @param  array<string, string>  $plus
     * @return array<string, string|int>
     */
    private function saisie(array $plus = []): array
    {
        return $plus + ['fournisseur' => 'dck', 'libelle' => 'Mail DCK', 'serveur' => 'mail.cabinet.test', 'port' => 993, 'identifiant' => 'direction@cabinet.test', 'dossier' => 'INBOX'];
    }
}

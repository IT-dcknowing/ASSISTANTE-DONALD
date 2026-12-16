<?php

namespace Modules\Courriels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Enums\Role;
use Modules\Courriels\Models\BoiteMailConfig;
use Tests\TestCase;

class BoitesMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_proprietaire_peut_ajouter_basculer_et_supprimer_boites_dck_et_google(): void
    {
        $user = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);

        $this->actingAs($user)
            ->get(route('courriels.boites.index'))
            ->assertOk()
            ->assertSee('Mail DCK')
            ->assertSee('Mail Google');

        $this->actingAs($user)
            ->post(route('courriels.boites.store'), [
                'fournisseur' => 'dck',
                'libelle' => 'Mail DCK',
                'serveur' => 'mail.dc-knowing.com',
                'port' => 993,
                'identifiant' => 'constant.keyman@dcknowing.com',
                'mot_de_passe' => 'secret-dck',
                'dossier' => 'INBOX',
            ])
            ->assertRedirect(route('courriels.boites.index'));

        $boite = BoiteMailConfig::query()->firstOrFail();
        $this->assertSame('dck', $boite->fournisseur);

        $this->actingAs($user)
            ->post(route('courriels.boites.basculer', $boite))
            ->assertRedirect();
        $this->assertFalse($boite->fresh()->actif);

        $this->actingAs($user)
            ->delete(route('courriels.boites.destroy', $boite))
            ->assertRedirect(route('courriels.boites.index'));
        $this->assertDatabaseCount('boites_mail', 0);
    }
}

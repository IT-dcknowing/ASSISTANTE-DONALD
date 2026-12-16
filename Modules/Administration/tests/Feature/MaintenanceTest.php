<?php

namespace Modules\Administration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Core\Enums\Pole;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Support\Totp;
use Modules\Taches\Models\Tache;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private function connecterSuperAdmin(): array
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => Role::SuperAdmin])->save();
        $secret = $admin->preparerDoubleAuth();
        $admin->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant()));

        return [$admin, $this->actingAs($admin)->withSession([ExigerConfirmationRecente::CLE => time()])];
    }

    public function test_un_non_super_admin_recoit_404_sur_maintenance(): void
    {
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire]);

        $this->actingAs($proprietaire)
            ->get(route('admin.maintenance.index'))
            ->assertNotFound();
    }

    public function test_super_admin_peut_vider_les_donnees_en_conservant_utilisateurs_et_memoire(): void
    {
        [$admin, $client] = $this->connecterSuperAdmin();
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire]);

        Tache::query()->create(['titre' => 'Tâche de test', 'pole' => Pole::Cabinet]);
        MemoireCategorie::query()->create(['nom' => 'Mémoire Clients', 'slug' => 'memoire-clients']);

        $client->post(route('admin.maintenance.vider'), [
            'confirmation' => 'VIDER',
            'conserver_memoire' => '1',
        ])->assertRedirect(route('admin.maintenance.index'))
            ->assertSessionHas('succes');

        $this->assertDatabaseCount('taches', 0);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseHas('users', ['id' => $proprietaire->id]);
        $this->assertDatabaseHas('memoire_categories', ['slug' => 'memoire-clients']);
    }
}

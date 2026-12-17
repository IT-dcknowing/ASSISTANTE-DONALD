<?php

namespace Modules\Administration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Support\Totp;
use Tests\TestCase;

class DrivesTest extends TestCase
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

    public function test_super_admin_peut_ajouter_basculer_et_supprimer_plusieurs_drives(): void
    {
        $this->connecterSuperAdmin()
            ->get(route('admin.drives.index'))
            ->assertOk()
            ->assertSee('Google Drives connectés');

        $this->connecterSuperAdmin()
            ->post(route('admin.drives.store'), [
                'type' => 'cabinet',
                'libelle' => 'Drive Cabinet DCK',
                'email' => 'constant.keyman@dcknowing.com',
                'client_id' => 'client-id-123',
                'client_secret' => 'secret-123',
                'refresh_token' => 'refresh-123',
                'dossier_id' => 'folder-abc',
            ])
            ->assertRedirect(route('admin.drives.index'));

        $drive = DriveGoogle::query()->firstOrFail();
        $this->assertSame('Drive Cabinet DCK', $drive->libelle);
        $this->assertArrayNotHasKey('refresh_token', $drive->toArray());

        $this->connecterSuperAdmin()
            ->post(route('admin.drives.basculer', $drive))
            ->assertRedirect();
        $this->assertFalse($drive->fresh()->actif);

        $this->connecterSuperAdmin()
            ->delete(route('admin.drives.destroy', $drive))
            ->assertRedirect(route('admin.drives.index'));
        $this->assertDatabaseCount('drives_google', 0);
    }
}

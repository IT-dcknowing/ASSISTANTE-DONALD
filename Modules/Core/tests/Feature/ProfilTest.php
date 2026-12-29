<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\Role;
use Tests\TestCase;

class ProfilTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_profil_affiche_sections_utilisateur_et_donald_et_enregistre_photos(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);

        $this->actingAs($user)
            ->get(route('core.profil'))
            ->assertOk()
            ->assertSee($user->name)
            ->assertSee('Donalde');

        $this->actingAs($user)
            ->put(route('core.profil.utilisateur'), [
                'name' => 'KEYMAN Constant',
                'email' => 'constant.keyman@dcknowing.com',
                'photo' => UploadedFile::fake()->image('constant.jpg', 200, 200),
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame('KEYMAN Constant', $user->name);
        $this->assertNotNull($user->avatar_chemin);
        Storage::disk('public')->assertExists($user->avatar_chemin);

        $this->actingAs($user)
            ->put(route('core.profil.donald'), [
                'nom' => 'Donalde',
                'fonction' => 'Assistante générale IA',
                'bio' => 'Toujours prête.',
                'photo' => UploadedFile::fake()->image('donald.png', 200, 200),
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('core.profil.photo', 'donald'))
            ->assertOk();
    }

    public function test_lien_installer_application_est_masque_dans_apk_android(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 DonaldAndroid/1.0')
            ->get(route('login'))
            ->assertOk()
            ->assertDontSee('Installer l’application Android');
    }
}

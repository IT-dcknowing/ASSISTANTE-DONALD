<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Enums\Pole;
use Modules\Core\Enums\Role;
use Modules\Taches\Models\Tache;
use Tests\TestCase;

class RappelsAutonomesTest extends TestCase
{
    use RefreshDatabase;

    public function test_donalde_emet_des_notifications_autonomes_pour_agenda_et_taches_en_retard(): void
    {
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);

        Evenement::query()->create([
            'titre' => 'RDV Banque NSIA',
            'pole' => Pole::Cabinet,
            'debut_at' => now()->addMinutes(15),
            'fin_at' => now()->addMinutes(45),
        ]);

        Tache::query()->create([
            'titre' => 'Relancer facture client',
            'pole' => Pole::Cabinet,
            'echeance_at' => today()->subDay(),
        ]);

        $this->artisan('donald:notifications:verifier')->assertSuccessful();

        $this->assertSame(2, $proprietaire->notifications()->count());

        // Second passage immédiat : aucun doublon créé.
        $this->artisan('donald:notifications:verifier')->assertSuccessful();
        $this->assertSame(2, $proprietaire->notifications()->count());
    }
}

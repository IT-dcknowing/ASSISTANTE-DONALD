<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\Setting;
use Tests\TestCase;

class AccesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_visiteur_est_redirige_vers_la_connexion(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_le_proprietaire_se_connecte(): void
    {
        $utilisateur = User::factory()->create(['password' => 'mot-de-passe-solide']);

        $this->post(route('core.connexion'), ['email' => $utilisateur->email, 'password' => 'mot-de-passe-solide'])
            ->assertRedirect(route('taches.index'));

        $this->assertAuthenticatedAs($utilisateur);
    }

    public function test_chaque_ecran_s_affiche(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['core.aujourdhui', 'taches.index', 'agenda.index', 'finances.index', 'finances.paiements.index', 'finances.budget.index', 'plan.index', 'contacts.index', 'assistant.index', 'rituels.index', 'core.reglages', 'core.notifications'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_les_heures_des_rituels_se_reglent(): void
    {
        $this->actingAs(User::factory()->create());

        $this->put(route('core.reglages.update'), collect(ReglagesController::definitions())->mapWithKeys(fn (array $d, string $cle): array => [str_replace('.', '__', $cle) => $d['defaut']])->merge(['rituels__briefing' => '06:30'])->all())->assertRedirect();

        $this->assertSame('06:30', Setting::lire('rituels.briefing'));
    }
}

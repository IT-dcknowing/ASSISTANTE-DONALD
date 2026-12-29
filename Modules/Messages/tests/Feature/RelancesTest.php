<?php

namespace Modules\Messages\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Services\Suivi;
use Modules\Courriels\Models\Courriel;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Tests\TestCase;

class RelancesTest extends TestCase
{
    use RefreshDatabase;

    private function envoyer(string $corps = 'Pouvez-vous m’envoyer les pièces ?'): Envoi
    {
        return Envoi::factory()->envoye()->create(['destinataire_nom' => 'Awa Koné', 'destinataire_adresse' => 'Awa@client.test', 'objet' => 'Pièces 2026', 'corps' => $corps, 'envoye_le' => now()->subDays(5)]);
    }

    public function test_un_correspondant_muet_donne_une_relance_prete_qui_ne_part_pas_seule(): void
    {
        Mail::fake();
        $proprietaire = User::factory()->create();
        $envoi = $this->envoyer();

        $this->artisan('donald:notifications:verifier', ['--rappels' => true]);
        $this->assertSame('Sans réponse de Awa Koné : Pièces 2026', $proprietaire->notifications()->sole()->data['titre']);

        $this->assertTrue(app(Suivi::class)->agir("relance:{$envoi->id}", 'relancer')['ok']);

        $relance = Envoi::query()->latest('id')->first();
        $this->assertSame(StatutEnvoi::AValider, $relance->statut);
        $this->assertSame('Relance : Pièces 2026', $relance->objet);
        $this->assertSame('Awa@client.test', $relance->destinataire_adresse);
        Mail::assertNothingOutgoing();
        $this->assertNull(app(Suivi::class)->trouver("relance:{$envoi->id}"));
    }

    public function test_rien_a_relancer_apres_une_reponse_ou_pour_un_simple_merci(): void
    {
        $this->envoyer('Bien reçu, bonne journée.');
        $envoi = $this->envoyer();
        $this->assertNotNull(app(Suivi::class)->trouver("relance:{$envoi->id}"));
        $this->assertCount(1, app(Suivi::class)->points());

        Courriel::factory()->create(['expediteur_email' => 'awa@client.test', 'recu_le' => now()->subDay()]);
        $this->assertNull(app(Suivi::class)->trouver("relance:{$envoi->id}"));
    }
}

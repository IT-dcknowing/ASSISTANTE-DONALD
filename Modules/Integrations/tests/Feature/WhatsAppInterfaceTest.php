<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Core\Enums\Role;
use Modules\Integrations\Models\MessageWhatsApp;
use Tests\TestCase;

class WhatsAppInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_proprietaire_peut_ouvrir_whatsapp_et_envoyer_un_message(): void
    {
        config([
            'integrations.whatsapp.jeton' => 'token-wa',
            'integrations.whatsapp.numero_id' => '123456',
            'integrations.whatsapp.version' => 'v21.0',
            'integrations.whatsapp.proprietaire' => '2250700000000',
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200),
        ]);

        $proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);

        $this->actingAs($proprietaire)
            ->get(route('integrations.whatsapp.index'))
            ->assertOk()
            ->assertSee('Discussions')
            ->assertSee('Style Donalde');

        $this->actingAs($proprietaire)
            ->post(route('integrations.whatsapp.envoyer'), [
                'numero' => '2250778941955',
                'mode' => 'libre',
                'texte' => 'Bonjour depuis Donalde.',
            ])
            ->assertRedirect(route('integrations.whatsapp.index', ['numero' => '2250778941955']));

        $this->assertDatabaseHas('messages_whatsapp', [
            'direction' => 'sortant',
            'numero' => '2250778941955',
            'contenu' => 'Bonjour depuis Donalde.',
        ]);
    }

    public function test_au_dela_de_cent_messages_les_plus_recents_restent_affiches_dans_l_ordre(): void
    {
        foreach (range(1, 130) as $i) {
            MessageWhatsApp::query()->create(['direction' => 'entrant', 'numero' => '2250778941955', 'type' => 'text', 'contenu' => "Message numéro {$i}.", 'recu_le' => now()]);
        }

        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]))
            ->get(route('integrations.whatsapp.index', ['numero' => '2250778941955']))
            ->assertOk()
            ->assertSeeInOrder(['Message numéro 31.', 'Message numéro 129.', 'Message numéro 130.'])
            ->assertDontSee('Message numéro 30.');
    }
}

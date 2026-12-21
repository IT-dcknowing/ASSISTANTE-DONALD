<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Core\Enums\Role;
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
            ->assertSee('Style Donald');

        $this->actingAs($proprietaire)
            ->post(route('integrations.whatsapp.envoyer'), [
                'numero' => '2250778941955',
                'mode' => 'libre',
                'texte' => 'Bonjour depuis Donald.',
            ])
            ->assertRedirect(route('integrations.whatsapp.index', ['numero' => '2250778941955']));

        $this->assertDatabaseHas('messages_whatsapp', [
            'direction' => 'sortant',
            'numero' => '2250778941955',
            'contenu' => 'Bonjour depuis Donald.',
        ]);
    }
}

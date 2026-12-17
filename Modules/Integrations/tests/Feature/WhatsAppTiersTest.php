<?php

namespace Modules\Integrations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Outils\EnvoyerWhatsAppTiers;
use Modules\Integrations\Outils\LireWhatsApp;
use Tests\TestCase;

class WhatsAppTiersTest extends TestCase
{
    use RefreshDatabase;

    public function test_outil_whatsapp_tiers_exige_validation_puis_envoie(): void
    {
        config([
            'integrations.whatsapp.jeton' => 'jeton-test',
            'integrations.whatsapp.numero_id' => '1336972212826885',
            'integrations.whatsapp.version' => 'v21.0',
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200),
        ]);

        $outil = app(EnvoyerWhatsAppTiers::class);

        $attente = $outil->executer([
            'destinataire' => '2250700000000',
            'message' => 'Bonjour Monsieur Koné',
            'valide' => false,
        ]);
        $this->assertFalse($attente['ok']);
        Http::assertNothingSent();

        $envoye = $outil->executer([
            'destinataire' => '2250700000000',
            'message' => 'Bonjour Monsieur Koné',
            'valide' => true,
        ]);
        $this->assertTrue($envoye['ok']);
        Http::assertSentCount(1);

        $lus = app(LireWhatsApp::class)->executer(['numero' => '2250700000000']);
        $this->assertTrue($lus['ok']);
        $this->assertCount(1, $lus['messages']);
        $this->assertSame('sortant', $lus['messages'][0]['direction']);
    }
}

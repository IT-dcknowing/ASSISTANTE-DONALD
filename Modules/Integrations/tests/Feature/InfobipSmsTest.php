<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Outils\EnvoyerSms;
use Tests\TestCase;

class InfobipSmsTest extends TestCase
{
    use RefreshDatabase;

    public function test_envoi_sms_manuel_et_par_outil_donald_via_infobip(): void
    {
        config([
            'services.infobip.url_base' => 'grd2me.api.infobip.com',
            'services.infobip.cle_api' => 'cle-test-infobip',
            'services.infobip.expediteur' => 'DC-KNOWING',
        ]);

        Http::fake([
            'https://grd2me.api.infobip.com/sms/2/text/advanced' => Http::response([
                'messages' => [['messageId' => 'msg-12345']],
            ], 200),
        ]);

        $user = User::factory()->create(['actif' => true]);

        $this->actingAs($user)
            ->post(route('integrations.sms.envoyer'), [
                'destinataire' => '2250700000000',
                'message' => 'Bonjour depuis Donald',
            ])
            ->assertRedirect()
            ->assertSessionHas('succes');

        $outil = app(EnvoyerSms::class);
        $resultat = $outil->executer([
            'destinataire' => '2250700000000',
            'message' => 'Rappel rendez-vous',
        ]);

        $this->assertTrue($resultat['ok']);
        $this->assertSame('msg-12345', $resultat['id_message']);
        Http::assertSentCount(2);
    }
}

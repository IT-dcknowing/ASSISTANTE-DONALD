<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Core\Enums\Role;
use Modules\Integrations\Services\WhatsApp;
use Tests\TestCase;

class InfobipSmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.infobip.url_base' => 'grd2me.api.infobip.com',
            'services.infobip.cle_api' => 'cle-test-infobip',
            'services.infobip.expediteur' => 'DC-KNOWING',
            'services.infobip.whatsapp_expediteur' => '+225 74 52 90 52',
        ]);
        Http::preventStrayRequests();
    }

    public function test_le_formulaire_sms_est_reserve_a_ceux_qui_gerent_les_envois(): void
    {
        Http::fake(['https://grd2me.api.infobip.com/sms/2/text/advanced' => Http::response(['messages' => [['messageId' => 'msg-1']]])]);
        $sms = ['destinataire' => '2250700000000', 'message' => 'Bonjour depuis Donalde'];

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]))
            ->post(route('integrations.sms.envoyer'), $sms)
            ->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]))
            ->post(route('integrations.sms.envoyer'), $sms)
            ->assertRedirect()
            ->assertSessionHas('succes');
        Http::assertSentCount(1);
    }

    public function test_le_secours_whatsapp_utilise_les_reglages_infobip_de_la_console(): void
    {
        config(['integrations.whatsapp.jeton' => 'jeton', 'integrations.whatsapp.numero_id' => '1', 'integrations.infobip' => null]);
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['error' => ['message' => '(#131070) autre application']], 400),
            'https://grd2me.api.infobip.com/whatsapp/1/message/text' => Http::response(['messageId' => 'w1']),
        ]);

        app(WhatsApp::class)->envoyerTexte('2250700000000', 'Bonjour');

        Http::assertSent(fn ($requete): bool => $requete->url() === 'https://grd2me.api.infobip.com/whatsapp/1/message/text'
            && $requete->hasHeader('Authorization', 'App cle-test-infobip')
            && $requete['from'] === '22574529052'
            && $requete['to'] === '2250700000000');
    }

    public function test_la_langue_du_modele_est_respectee(): void
    {
        config(['integrations.whatsapp.jeton' => 'jeton', 'integrations.whatsapp.numero_id' => '1', 'integrations.whatsapp.langue_modele' => 'fr']);
        Http::fake(['https://graph.facebook.com/*' => Http::response([])]);

        app(WhatsApp::class)->envoyerModele('2250700000000', 'rappel', ['a'], 'en_US');
        app(WhatsApp::class)->envoyerModele('2250700000000', 'rappel', ['a']);

        $langues = Http::recorded()->map(fn (array $paire): string => $paire[0]['template']['language']['code'])->all();
        $this->assertSame(['en_US', 'fr'], $langues);
    }
}

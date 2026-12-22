<?php

namespace Modules\Integrations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Modules\Integrations\Jobs\TraiterMessageWhatsApp;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'integrations.whatsapp.jeton_verification' => 'jeton-test',
            'integrations.whatsapp.secret_app' => 'secret-test',
            'integrations.whatsapp.proprietaire' => '+225 07 00 00 00 01',
        ]);
    }

    public function test_meta_verifie_le_webhook(): void
    {
        $this->get(route('api.whatsapp.verifier').'?hub.mode=subscribe&hub.verify_token=jeton-test&hub.challenge=12345')
            ->assertOk()->assertSee('12345');

        $this->get(route('api.whatsapp.verifier').'?hub.mode=subscribe&hub.verify_token=faux&hub.challenge=12345')
            ->assertForbidden();
    }

    public function test_une_signature_invalide_est_rejetee(): void
    {
        $this->postJson(route('api.whatsapp.recevoir'), $this->charge('2250700000001'), ['X-Hub-Signature-256' => 'sha256=faux'])
            ->assertForbidden();
    }

    public function test_seul_le_proprietaire_parle_a_donalde(): void
    {
        Queue::fake();

        $this->envoyer($this->charge('2250700000001'))->assertOk();
        $this->envoyer($this->charge('2250799999999'))->assertOk();

        Queue::assertPushed(TraiterMessageWhatsApp::class, 1);
    }

    public function test_un_message_redistribue_par_meta_n_est_traite_qu_une_fois(): void
    {
        Queue::fake();
        $charge = $this->charge('2250700000001');
        $charge['entry'][0]['changes'][0]['value']['messages'][0]['id'] = 'wamid.42';

        $this->envoyer($charge)->assertOk();
        $this->envoyer($charge)->assertOk();

        Queue::assertPushed(TraiterMessageWhatsApp::class, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function charge(string $expediteur): array
    {
        return ['entry' => [['changes' => [['value' => ['messages' => [['from' => $expediteur, 'type' => 'text', 'text' => ['body' => 'Mes tâches du jour ?']]]]]]]]];
    }

    /**
     * @param  array<string, mixed>  $charge
     */
    private function envoyer(array $charge): TestResponse
    {
        $contenu = json_encode($charge);

        return $this->call('POST', route('api.whatsapp.recevoir'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $contenu, 'secret-test'),
        ], $contenu);
    }
}

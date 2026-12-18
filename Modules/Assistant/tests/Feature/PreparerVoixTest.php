<?php

namespace Modules\Assistant\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Assistant\Support\Phrases;
use Tests\TestCase;

class PreparerVoixTest extends TestCase
{
    public function test_sans_voix_clonee_la_commande_l_indique(): void
    {
        config(['assistant.voix.cle_api' => null, 'assistant.voix.voix_id' => null]);

        $this->artisan('donald:voix:preparer')->assertFailed();
    }

    public function test_les_phrases_fixes_restent_lues_avec_la_voix_clonee_quand_elevenlabs_ne_repond_plus(): void
    {
        Storage::fake('local');
        config(['assistant.voix.cle_api' => 'cle-de-test', 'assistant.voix.voix_id' => 'voix-de-test']);
        Http::fake(['api.elevenlabs.io/*' => Http::response('audio-clone', 200, ['Content-Type' => 'audio/mpeg'])]);

        $this->artisan('donald:voix:preparer')->assertSuccessful();
        Http::assertSentCount(count(Phrases::toutes()));

        Http::fake(['api.elevenlabs.io/*' => Http::response('', 503)]);
        $this->assertSame('audio-clone', app(SyntheseVocale::class)->synthetiser(Phrases::MOTEUR_INJOIGNABLE));
    }

    public function test_la_vitesse_de_la_voix_est_transmise_et_bornee_dans_les_reglages(): void
    {
        Storage::fake('local');
        config([
            'assistant.voix.cle_api' => 'cle-de-test',
            'assistant.voix.voix_id' => 'voix-de-test',
            'assistant.voix.vitesse' => '0,85',
        ]);
        Http::fake(['api.elevenlabs.io/*' => Http::response('audio-85', 200, ['Content-Type' => 'audio/mpeg'])]);

        $this->assertSame('audio-85', app(SyntheseVocale::class)->synthetiser('Bonjour Constant.'));

        Http::assertSent(fn ($requete) => ($requete['voice_settings']['speed'] ?? null) === 0.85);
    }
}

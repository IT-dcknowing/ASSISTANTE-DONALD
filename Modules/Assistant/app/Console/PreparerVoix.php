<?php

namespace Modules\Assistant\Console;

use Illuminate\Console\Command;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Assistant\Support\Phrases;
use Throwable;

/**
 * Pré-enregistre les phrases fixes de Donalde avec la voix clonée : elles
 * restent lues avec cette voix même si le moteur ou ElevenLabs sont injoignables.
 */
class PreparerVoix extends Command
{
    protected $signature = 'donald:voix:preparer';

    protected $description = 'Enregistre avec la voix clonée les phrases fixes de Donalde (messages d\'indisponibilité, confirmations)';

    public function handle(SyntheseVocale $synthese): int
    {
        if (! $synthese->estConfiguree()) {
            $this->error('Voix clonée non configurée : renseignez ELEVENLABS_API_KEY et ELEVENLABS_VOICE_ID (ou la connexion « Voix de Donalde » dans la console).');

            return self::FAILURE;
        }

        foreach (Phrases::toutes() as $phrase) {
            try {
                $synthese->synthetiser($phrase);
                $this->info("Enregistrée : {$phrase}");
            } catch (Throwable $exception) {
                $this->error("Échec : {$phrase} ({$exception->getMessage()})");

                return self::FAILURE;
            }
        }

        $this->info('Les phrases fixes seront lues avec la voix clonée, même hors connexion du moteur.');

        return self::SUCCESS;
    }
}

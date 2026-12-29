<?php

namespace Modules\Assistant\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Crée la voix clonée de Donalde chez ElevenLabs (Instant Voice Cloning)
 * à partir de l'échantillon fourni, puis affiche l'identifiant à mettre dans .env.
 */
class ClonerVoix extends Command
{
    protected $signature = 'donalde:voix:cloner
        {--fichier= : Échantillon audio (par défaut resources/voix/donalde-reference.mp3 du module)}
        {--nom=Donalde : Nom de la voix chez ElevenLabs}';

    /** @var list<string> */
    protected $aliases = ['donald:voix:cloner'];

    protected $description = 'Clone la voix de Donalde chez ElevenLabs à partir de l\'échantillon fourni';

    public function handle(): int
    {
        $cle = config('assistant.voix.cle_api');
        if (! $cle) {
            $this->error('Renseignez ELEVENLABS_API_KEY dans .env.');

            return self::FAILURE;
        }

        $fichier = $this->option('fichier') ?: module_path('Assistant', 'resources/voix/donalde-reference.mp3');
        if (! is_file($fichier)) {
            $this->error("Échantillon introuvable : {$fichier}");

            return self::FAILURE;
        }

        $this->info('Envoi de l\'échantillon à ElevenLabs…');
        $this->warn('Rappel : vous devez disposer du consentement de la personne dont la voix est clonée.');

        $reponse = Http::withHeaders(['xi-api-key' => $cle])
            ->timeout(120)
            ->attach('files', (string) file_get_contents($fichier), basename($fichier))
            ->post('https://api.elevenlabs.io/v1/voices/add', [
                'name' => $this->option('nom'),
                'description' => 'Voix de Donalde, assistante générale IA (français, Côte d\'Ivoire)',
                'remove_background_noise' => 'true',
            ]);

        if ($reponse->failed()) {
            $this->error('ElevenLabs a refusé la demande : '.$reponse->body());

            return self::FAILURE;
        }

        $identifiant = $reponse->json('voice_id');
        $this->newLine();
        $this->info('Voix créée. Ajoutez cette ligne à votre fichier .env :');
        $this->line("ELEVENLABS_VOICE_ID={$identifiant}");
        $this->comment('Puis lancez « php artisan donald:voix:preparer » : les messages fixes seront lus avec cette voix.');
        $this->comment('Un échantillon plus long (1 à 3 minutes, voix claire, sans musique) améliore nettement la ressemblance.');

        return self::SUCCESS;
    }
}

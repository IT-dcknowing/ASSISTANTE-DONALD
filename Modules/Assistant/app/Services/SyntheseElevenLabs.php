<?php

namespace Modules\Assistant\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Core\Models\Mesure;

/**
 * Voix clonée de Donald via ElevenLabs (voir la commande donalde:voix:cloner).
 * Les audios sont mis en cache sur disque pour ne pas payer deux fois la même phrase.
 */
class SyntheseElevenLabs implements SyntheseVocale
{
    /**
     * @param  array{cle_api: ?string, voix_id: ?string, modele: string, vitesse?: float|int|string|null}  $config
     */
    public function __construct(private array $config) {}

    public function estConfiguree(): bool
    {
        return filled($this->config['cle_api']) && filled($this->config['voix_id']);
    }

    public function synthetiser(string $texte): string
    {
        $vitesse = $this->vitesseNormale();
        $chemin = 'voix-cache/'.sha1($this->config['voix_id'].'|'.$vitesse.'|'.$texte).'.mp3';
        $disque = Storage::disk('local');

        if ($disque->exists($chemin)) {
            return (string) $disque->get($chemin);
        }

        $debut = microtime(true);
        $audio = Http::withHeaders(['xi-api-key' => $this->config['cle_api'], 'Accept' => 'audio/mpeg'])
            ->timeout(60)
            ->post("https://api.elevenlabs.io/v1/text-to-speech/{$this->config['voix_id']}?output_format=mp3_44100_128", [
                'text' => $texte,
                'model_id' => $this->config['modele'],
                'voice_settings' => [
                    'stability' => 0.60,
                    'similarity_boost' => 0.95,
                    'style' => 0.05,
                    'use_speaker_boost' => true,
                    'speed' => $vitesse,
                ],
            ])
            ->throw()
            ->body();
        Mesure::noter('voix', 'Synthèse vocale', $debut);

        $disque->put($chemin, $audio);

        return $audio;
    }

    private function vitesseNormale(): float
    {
        $brute = $this->config['vitesse'] ?? 1.00;
        if (is_string($brute)) {
            $brute = str_replace(',', '.', trim($brute));
        }
        $valeur = is_numeric($brute) ? (float) $brute : 1.00;

        return round(max(0.7, min(1.2, $valeur)), 2);
    }
}

<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Integrations\Services\ClientGoogleDrive;

/**
 * Document Google Drive ouvert dans l'application : une copie de passage, le
 * temps de la lecture, puis effacée. Le Drive reste la seule bibliothèque.
 */
class LectureDrive
{
    private const DOSSIER = 'drive-lecture';

    public function __construct(private ClientGoogleDrive $client) {}

    /**
     * @return array{nom: string, mime: string, chemin: string}
     */
    public function ouvrir(DriveGoogle $drive, string $fichier): array
    {
        $cle = sha1($drive->id.'|'.$fichier);
        $chemin = self::DOSSIER."/{$cle}";
        $connu = Cache::get("documents.drive.{$cle}");
        if (is_array($connu) && Storage::disk('local')->exists($chemin)) {
            return $connu + ['chemin' => $chemin];
        }

        $lu = $this->client->telecharger($drive, $fichier, (int) config('documents.drive.taille_max', 40_000_000));
        $this->oublierLesAnciens();
        Storage::disk('local')->put($chemin, $lu['contenu']);
        $fiche = ['nom' => $lu['nom'], 'mime' => $lu['mime']];
        Cache::put("documents.drive.{$cle}", $fiche, now()->addMinutes((int) config('documents.drive.minutes', 120)));

        return $fiche + ['chemin' => $chemin];
    }

    public function oublierLesAnciens(): void
    {
        $disque = Storage::disk('local');
        $limite = now()->subMinutes((int) config('documents.drive.minutes', 120))->getTimestamp();
        foreach ($disque->files(self::DOSSIER) as $fichier) {
            if ($disque->lastModified($fichier) < $limite) {
                $disque->delete($fichier);
            }
        }
    }
}

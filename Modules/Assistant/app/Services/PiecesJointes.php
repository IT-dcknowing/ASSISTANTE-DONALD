<?php

namespace Modules\Assistant\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Assistant\Models\Message;

/**
 * PDF et images joints à la discussion : rangés à l'envoi (les grandes photos
 * sont réduites), puis relus pour être transmis à Claude avec le message.
 */
class PiecesJointes
{
    private const IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    private const DOSSIER = 'pieces-jointes';

    /** Taille réelle maximale par requête (l'API accepte 32 Mo une fois encodé). */
    private const OCTETS_MAX = 20_000_000;

    private const OCTETS_IMAGE_MAX = 3_700_000;

    private const COTE_MAX = 2000;

    private const IMAGES_MAX = 20;

    /**
     * Range le fichier ; « piece » vaut null si Claude ne peut pas le lire.
     *
     * @return array{piece: ?array{nom: string, chemin: string, mime: string}, probleme: ?string}
     */
    public function ranger(UploadedFile $fichier): array
    {
        $chemin = (string) $fichier->store(self::DOSSIER, 'local');
        $mime = (string) $fichier->getMimeType();
        $nom = $fichier->getClientOriginalName();

        if ($mime === 'application/pdf') {
            return $fichier->getSize() > self::OCTETS_MAX
                ? ['piece' => null, 'probleme' => 'PDF trop lourd pour être lu (20 Mo maximum)']
                : ['piece' => ['nom' => $nom, 'chemin' => $chemin, 'mime' => $mime], 'probleme' => null];
        }

        if (in_array($mime, self::IMAGES, true)) {
            return $this->rangerImage($chemin, $mime, $nom);
        }

        return str_starts_with($mime, 'image/')
            ? ['piece' => null, 'probleme' => 'format d’image non lisible : renvoyer en JPEG ou PNG']
            : ['piece' => null, 'probleme' => null];
    }

    /**
     * Blocs à placer avant le texte de chaque message, les plus récents d'abord
     * servis dans la limite de taille.
     *
     * @param  Collection<int, Message>  $messages  Du plus ancien au plus récent
     * @return array<int, list<array<string, mixed>>> Blocs par identifiant de message
     */
    public function blocs(Collection $messages): array
    {
        $disque = Storage::disk('local');
        $reste = self::OCTETS_MAX;
        $images = 0;
        $blocs = [];

        foreach ($messages->reverse() as $message) {
            foreach ($message->pieces ?? [] as $piece) {
                $estImage = $piece['mime'] !== 'application/pdf';
                $octets = $disque->exists($piece['chemin']) ? $disque->size($piece['chemin']) : 0;

                if ($octets === 0 || $octets > $reste || ($estImage && $images >= self::IMAGES_MAX)) {
                    $blocs[$message->id][] = ['type' => 'text', 'text' => "[Le fichier « {$piece['nom']} » n’est plus transmis ici : si tu en as besoin, demande de le joindre à nouveau.]"];

                    continue;
                }

                $reste -= $octets;
                $images += $estImage ? 1 : 0;
                $source = ['type' => 'base64', 'mediaType' => $piece['mime'], 'data' => base64_encode((string) $disque->get($piece['chemin']))];
                $blocs[$message->id][] = $estImage
                    ? ['type' => 'image', 'source' => $source]
                    : ['type' => 'document', 'source' => $source, 'title' => Str::limit($piece['nom'], 200)];
            }
        }

        return $blocs;
    }

    /**
     * @return array{piece: ?array{nom: string, chemin: string, mime: string}, probleme: ?string}
     */
    private function rangerImage(string $chemin, string $mime, string $nom): array
    {
        $disque = Storage::disk('local');
        $infos = @getimagesize($disque->path($chemin));
        if ($infos === false) {
            return ['piece' => null, 'probleme' => 'image abîmée, illisible'];
        }

        [$largeur, $hauteur] = $infos;
        if (max($largeur, $hauteur) <= self::COTE_MAX && $disque->size($chemin) <= self::OCTETS_IMAGE_MAX) {
            return ['piece' => ['nom' => $nom, 'chemin' => $chemin, 'mime' => $mime], 'probleme' => null];
        }

        $reduite = $this->reduire($disque->path($chemin), $largeur, $hauteur, $mime);
        if ($reduite === null) {
            return ['piece' => null, 'probleme' => 'image trop grande pour être lue : renvoyer une version plus petite'];
        }

        $cheminReduit = self::DOSSIER.'/'.Str::random(40).'.jpg';
        $disque->put($cheminReduit, $reduite);

        return ['piece' => ['nom' => $nom, 'chemin' => $cheminReduit, 'mime' => 'image/jpeg'], 'probleme' => null];
    }

    private function reduire(string $fichier, int $largeur, int $hauteur, string $mime): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! $this->memoireSuffisante($largeur * $hauteur * 5 + 40_000_000)) {
            return null;
        }

        $source = @imagecreatefromstring((string) file_get_contents($fichier));
        if ($source === false) {
            return null;
        }

        $echelle = min(1, self::COTE_MAX / max($largeur, $hauteur));
        $l = max(1, (int) round($largeur * $echelle));
        $h = max(1, (int) round($hauteur * $echelle));
        $reduite = imagecreatetruecolor($l, $h);
        imagefill($reduite, 0, 0, (int) imagecolorallocate($reduite, 255, 255, 255));
        imagecopyresampled($reduite, $source, 0, 0, 0, 0, $l, $h, $largeur, $hauteur);

        // Les photos de téléphone portent leur sens de lecture à part : l'appliquer avant de le perdre.
        $orientation = $mime === 'image/jpeg' && function_exists('exif_read_data') ? (@exif_read_data($fichier)['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $reduite = imagerotate($reduite, $angle, 0);
        }

        ob_start();
        imagejpeg($reduite, null, 85);

        return (string) ob_get_clean();
    }

    private function memoireSuffisante(int $octets): bool
    {
        $limite = ini_parse_quantity((string) ini_get('memory_limit'));

        return $limite <= 0 || $limite - memory_get_usage() > $octets;
    }
}

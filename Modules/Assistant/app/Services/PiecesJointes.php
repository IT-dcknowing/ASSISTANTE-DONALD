<?php

namespace Modules\Assistant\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Assistant\Contracts\Transcription;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Support\TypeFichier;
use Throwable;

/**
 * Fichiers de la discussion : rangés tels quels sur le disque privé à l'envoi,
 * puis présentés à Claude avec le message (document ou image, texte extrait,
 * transcription, et dépôt dans l'espace d'analyse quand il est actif).
 *
 * @phpstan-type Piece array{nom: string, chemin: string, mime: string, taille?: int, lecture?: string, extrait?: string, probleme?: string, distant?: string, distant_fin?: int}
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

    /** Caractères de texte transmis par fichier, et par tableau quand l'espace d'analyse peut ouvrir le fichier entier. */
    private const CARACTERES_MAX = 60_000;

    private const CARACTERES_TABLEAU = 12_000;

    /** Caractères transmis pour l'ensemble de la discussion. */
    private const CARACTERES_TOTAL = 240_000;

    private const OCTETS_SON_MAX = 26_000_000;

    public function __construct(private ExtraitFichier $extraits, private Transcription $transcription) {}

    /**
     * Range le fichier d'origine et prépare ce qui servira à le lire.
     *
     * @return Piece
     */
    public function ranger(UploadedFile $fichier): array
    {
        $nom = TypeFichier::nomSur($fichier->getClientOriginalName());
        $mime = (string) $fichier->getMimeType();
        $chemin = (string) $fichier->storeAs(self::DOSSIER, Str::random(40).TypeFichier::extensionSure($nom), 'local');
        $piece = ['nom' => $nom, 'chemin' => $chemin, 'mime' => $mime, 'taille' => (int) $fichier->getSize()];

        if (str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml') {
            return [...$piece, ...$this->preparerImage($chemin, $mime)];
        }

        $texte = $mime === 'application/pdf' ? null : $this->extraits->lire(Storage::disk('local')->path($chemin), $nom);

        return $texte === null ? $piece : [...$piece, 'extrait' => $this->garderTexte($texte)];
    }

    /**
     * Blocs à placer avant le texte de chaque message, les plus récents d'abord
     * servis dans les limites de taille.
     *
     * @param  Collection<int, Message>  $messages  Du plus ancien au plus récent
     * @param  bool  $visibles  Joindre les PDF et les images eux-mêmes
     * @param  bool  $espace  L'espace d'analyse est actif : les fichiers déposés y sont ouverts
     * @return array<int, list<array<string, mixed>>> Blocs par identifiant de message
     */
    public function blocs(Collection $messages, bool $visibles = true, bool $espace = false): array
    {
        $octets = self::OCTETS_MAX;
        $caracteres = self::CARACTERES_TOTAL;
        $images = self::IMAGES_MAX;
        $blocs = [];

        foreach ($messages->reverse() as $message) {
            if ($message->role !== 'user' || ! $message->pieces) {
                continue;
            }

            $this->transcrireSons($message);
            $vus = $depots = $textes = [];
            foreach ($message->pieces as $piece) {
                $famille = TypeFichier::famille($piece['nom'], $piece['mime']);
                $bloc = $visibles ? $this->blocVisible($piece, $octets, $images) : null;
                $depose = $espace && isset($piece['distant']);

                if ($bloc !== null) {
                    $vus[] = $bloc;
                }
                if ($depose) {
                    $depots[] = ['type' => 'container_upload', 'fileID' => $piece['distant']];
                }

                $limite = $depose && $famille === 'tableur' ? self::CARACTERES_TABLEAU : self::CARACTERES_MAX;
                $texte = $this->texte($piece, min($limite, $caracteres), $depose);
                $caracteres -= mb_strlen($texte ?? '');
                $textes[] = ['type' => 'text', 'text' => $this->legende($piece, $famille, $bloc !== null, $depose, $texte)];
            }

            $blocs[$message->id] = [...$vus, ...$depots, ...$textes];
        }

        return $blocs;
    }

    /**
     * Range un fichier produit par Donalde.
     *
     * @return Piece
     */
    public function rangerProduit(string $contenu, string $nom, string $mime): array
    {
        $nom = TypeFichier::nomSur($nom);
        $chemin = self::DOSSIER.'/'.Str::random(40).TypeFichier::extensionSure($nom);
        Storage::disk('local')->put($chemin, $contenu);

        return ['nom' => $nom, 'chemin' => $chemin, 'mime' => $mime, 'taille' => strlen($contenu)];
    }

    /**
     * Efface du disque tous les fichiers de ces messages.
     *
     * @param  Collection<int, Message>  $messages
     */
    public function effacer(Collection $messages): void
    {
        $chemins = $messages->flatMap(fn (Message $message): array => $message->pieces ?? [])
            ->flatMap(fn (array $piece): array => [$piece['chemin'], $piece['lecture'] ?? null, $piece['extrait'] ?? null])
            ->filter()->unique()->values()->all();

        Storage::disk('local')->delete($chemins);
    }

    /**
     * PDF ou image montré tel quel à Claude, s'il tient dans la limite restante.
     *
     * @param  Piece  $piece
     * @return ?array<string, mixed>
     */
    private function blocVisible(array $piece, int &$octets, int &$images): ?array
    {
        $chemin = $piece['lecture'] ?? $piece['chemin'];
        $mime = isset($piece['lecture']) ? 'image/jpeg' : $piece['mime'];
        $estImage = in_array($mime, self::IMAGES, true);
        if (isset($piece['probleme']) || (! $estImage && $mime !== 'application/pdf') || ($estImage && $images <= 0)) {
            return null;
        }

        $disque = Storage::disk('local');
        $taille = $disque->exists($chemin) ? $disque->size($chemin) : 0;
        if ($taille === 0 || $taille > $octets) {
            return null;
        }

        $octets -= $taille;
        $images -= $estImage ? 1 : 0;
        $source = ['type' => 'base64', 'mediaType' => $mime, 'data' => base64_encode((string) $disque->get($chemin))];

        return $estImage
            ? ['type' => 'image', 'source' => $source]
            : ['type' => 'document', 'source' => $source, 'title' => Str::limit($piece['nom'], 200)];
    }

    /**
     * @param  Piece  $piece
     */
    private function texte(array $piece, int $limite, bool $depose): ?string
    {
        $texte = isset($piece['extrait']) ? Storage::disk('local')->get($piece['extrait']) : null;
        if ($texte === null || $limite <= 0) {
            return null;
        }

        $longueur = mb_strlen($texte);
        if ($longueur <= $limite) {
            return $texte;
        }

        return mb_substr($texte, 0, $limite)."\n[Texte coupé ici : {$limite} caractères montrés sur {$longueur}. ".($depose ? 'Ouvre le fichier entier dans ton espace d’analyse.' : 'La suite n’a pas été lue.').']';
    }

    /**
     * @param  Piece  $piece
     */
    private function legende(array $piece, string $famille, bool $visible, bool $depose, ?string $texte): string
    {
        $etat = match (true) {
            $visible => 'montré ci-dessus',
            $texte !== null && in_array($famille, ['audio', 'video'], true) => 'paroles transcrites ci-dessous (les images et les sons ne sont pas vus)',
            $texte !== null => 'texte ci-dessous',
            $depose => 'à ouvrir dans ton espace d’analyse',
            default => 'contenu NON LU : '.($piece['probleme'] ?? 'il n’est pas lisible ici, demande de le joindre à nouveau ou dans un autre format'),
        };
        $etat .= $depose && ($visible || $texte !== null) ? ', fichier complet dans ton espace d’analyse' : '';
        $legende = "[Fichier joint « {$piece['nom']} » ({$piece['mime']}, ".TypeFichier::tailleAffichee($piece['taille'] ?? 0).") : {$etat}.]";

        return $texte === null ? $legende : "{$legende}\n<contenu_du_fichier>\n{$texte}\n</contenu_du_fichier>";
    }

    /**
     * Enregistrements audio et vidéo : paroles transcrites une seule fois.
     */
    private function transcrireSons(Message $message): void
    {
        if (! $this->transcription->estConfiguree()) {
            return;
        }

        $pieces = $message->pieces ?? [];
        foreach ($pieces as $i => $piece) {
            if (! in_array(TypeFichier::famille($piece['nom'], $piece['mime']), ['audio', 'video'], true)
                || isset($piece['extrait']) || isset($piece['probleme'])) {
                continue;
            }

            if (($piece['taille'] ?? 0) > self::OCTETS_SON_MAX) {
                $pieces[$i]['probleme'] = 'enregistrement trop lourd pour être transcrit (25 Mo maximum)';

                continue;
            }

            try {
                $paroles = trim($this->transcription->transcrire(Storage::disk('local')->path($piece['chemin'])));
                $pieces[$i] += $paroles === '' ? ['probleme' => 'aucune parole reconnue dans l’enregistrement'] : ['extrait' => $this->garderTexte($paroles)];
            } catch (Throwable $exception) {
                Log::warning('Donalde : enregistrement joint non transcrit', ['message' => $exception->getMessage()]);
            }
        }

        if ($pieces !== $message->pieces) {
            $message->update(['pieces' => $pieces]);
        }
    }

    private function garderTexte(string $texte): string
    {
        $chemin = self::DOSSIER.'/'.Str::random(40).'.txt';
        Storage::disk('local')->put($chemin, $texte);

        return $chemin;
    }

    /**
     * Version lisible par Claude quand l'image est trop grande ou d'un autre format ; l'original est gardé.
     *
     * @return array{lecture?: string, probleme?: string}
     */
    private function preparerImage(string $chemin, string $mime): array
    {
        $disque = Storage::disk('local');
        $infos = @getimagesize($disque->path($chemin));
        $lisible = in_array($mime, self::IMAGES, true);
        if ($infos === false) {
            return ['probleme' => $lisible ? 'image abîmée' : 'format d’image non lisible, à renvoyer en JPEG ou PNG'];
        }

        [$largeur, $hauteur] = $infos;
        if ($lisible && max($largeur, $hauteur) <= self::COTE_MAX && $disque->size($chemin) <= self::OCTETS_IMAGE_MAX) {
            return [];
        }

        $reduite = $this->reduire($disque->path($chemin), $largeur, $hauteur, $mime);
        if ($reduite === null) {
            return ['probleme' => $lisible ? 'image trop grande, à renvoyer en plus petit' : 'format d’image non lisible, à renvoyer en JPEG ou PNG'];
        }

        $lecture = self::DOSSIER.'/'.Str::random(40).'.jpg';
        $disque->put($lecture, $reduite);

        return ['lecture' => $lecture];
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

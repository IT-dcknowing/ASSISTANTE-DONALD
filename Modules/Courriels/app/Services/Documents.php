<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Support\DocumentJoint;
use Modules\Courriels\Support\MessageMime;
use Modules\Courriels\Support\TexteBureautique;

/**
 * Prépare les documents joints à un courriel pour la lecture par Claude :
 * PDF et images tels quels, Word, Excel, PowerPoint et textes sous forme de
 * texte. Le format est reconnu au contenu, jamais au nom ni au type annoncés.
 */
class Documents
{
    private const IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /** Total transmis pour un message, avant encodage. */
    private const OCTETS_MAX = 18_000_000;

    private const OCTETS_IMAGE_MAX = 3_700_000;

    private const COTE_MAX = 2000;

    private const TEXTE_MAX = 40_000;

    /**
     * @return list<DocumentJoint> Images de signature et logos exclus
     */
    public function pour(Courriel $courriel): array
    {
        $maximum = max(0, (int) config('courriels.documents.maximum_par_message', 6));
        $documents = [];
        $octets = 0;
        $lisibles = 0;

        foreach ($courriel->pieces_jointes ?? [] as $piece) {
            $nom = Str::limit(trim((string) preg_replace('/[\p{C}<>]+/u', ' ', (string) ($piece['nom'] ?? 'document'))), 150) ?: 'document';
            $document = $this->lire($nom, (string) ($piece['chemin'] ?? ''), (bool) ($piece['incomplet'] ?? false));
            if ($document === null) {
                continue;
            }

            if ($document->estLisible()) {
                $octets += $document->estBinaire() ? strlen($document->contenu) : 0;
                if (++$lisibles > $maximum) {
                    $document = DocumentJoint::illisible($nom, "au-delà de {$maximum} documents par message");
                } elseif ($octets > self::OCTETS_MAX) {
                    $document = DocumentJoint::illisible($nom, 'documents trop lourds');
                }
            }
            $documents[] = $document;
        }

        return $documents;
    }

    /**
     * @return ?DocumentJoint null pour une image décorative
     */
    private function lire(string $nom, string $chemin, bool $incomplet): ?DocumentJoint
    {
        $disque = Storage::disk('local');
        if ($chemin === '' || ! $disque->exists($chemin)) {
            return DocumentJoint::illisible($nom, 'fichier introuvable');
        }
        if ($incomplet) {
            return DocumentJoint::illisible($nom, 'document trop lourd, reçu en partie seulement');
        }
        if ($disque->size($chemin) > self::OCTETS_MAX) {
            return DocumentJoint::illisible($nom, 'document trop lourd');
        }

        $fichier = $disque->path($chemin);
        $debut = (string) file_get_contents($fichier, length: 1024);

        return match (true) {
            str_contains($debut, '%PDF-') => $this->pdf($nom, $fichier),
            @getimagesize($fichier) !== false => $this->image($nom, $fichier),
            str_starts_with($debut, "PK\x03\x04") => $this->bureautique($nom, $fichier),
            str_starts_with($debut, "\xD0\xCF\x11\xE0") => DocumentJoint::illisible($nom, 'ancien format Office ou fichier protégé par mot de passe'),
            default => $this->texte($nom, $fichier, $debut),
        };
    }

    private function pdf(string $nom, string $fichier): DocumentJoint
    {
        $contenu = (string) file_get_contents($fichier);

        return preg_match('#/Encrypt\s+\d+\s+\d+\s+R#', $contenu) === 1
            ? DocumentJoint::illisible($nom, 'PDF protégé')
            : new DocumentJoint($nom, 'pdf', 'application/pdf', $contenu);
    }

    private function image(string $nom, string $fichier): ?DocumentJoint
    {
        $infos = getimagesize($fichier);
        [$largeur, $hauteur] = $infos;
        $type = $infos['mime'];
        $octets = (int) filesize($fichier);

        if (min($largeur, $hauteur) < 150 || $octets < 8_000) {
            return null;
        }
        if (! in_array($type, self::IMAGES, true)) {
            return DocumentJoint::illisible($nom, 'format d’image non lisible');
        }
        if (max($largeur, $hauteur) <= self::COTE_MAX && $octets <= self::OCTETS_IMAGE_MAX) {
            return new DocumentJoint($nom, 'image', $type, (string) file_get_contents($fichier));
        }

        $reduite = $this->reduire($fichier, $largeur, $hauteur);

        return $reduite === null
            ? DocumentJoint::illisible($nom, 'image trop grande')
            : new DocumentJoint($nom, 'image', 'image/jpeg', $reduite);
    }

    /**
     * Version JPEG réduite et redressée ; null si l'image est illisible ou trop grande pour la mémoire.
     */
    private function reduire(string $fichier, int $largeur, int $hauteur): ?string
    {
        $limite = ini_parse_quantity((string) ini_get('memory_limit'));
        if (! function_exists('imagecreatefromstring') || $largeur * $hauteur > 60_000_000
            || ($limite > 0 && $limite - memory_get_usage() < $largeur * $hauteur * 5 + 40_000_000)) {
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

        // Les photos de téléphone portent leur sens de lecture à part.
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($fichier)['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        ob_start();
        imagejpeg($angle === 0 ? $reduite : imagerotate($reduite, $angle, 0), null, 85);

        return (string) ob_get_clean();
    }

    private function bureautique(string $nom, string $fichier): DocumentJoint
    {
        $texte = TexteBureautique::extraire($fichier);

        return $texte === null
            ? DocumentJoint::illisible($nom, 'archive ou format non pris en charge')
            : $this->enTexte($nom, $texte);
    }

    private function texte(string $nom, string $fichier, string $debut): DocumentJoint
    {
        // Un octet nul signale un fichier binaire (vidéo, son, programme…).
        if ($debut === '' || str_contains($debut, "\0")) {
            return DocumentJoint::illisible($nom, $debut === '' ? 'fichier vide' : 'format non pris en charge');
        }

        $brut = (string) file_get_contents($fichier, length: 2_000_000);

        $entete = substr($brut, 0, 20_000);
        if (preg_match('/^From:.*@/im', $entete) === 1 && preg_match('/^(MIME-Version|Message-ID|Received):/im', $entete) === 1) {
            $message = MessageMime::analyser($brut);
            $brut = 'De : '.$message['expediteur_nom'].' <'.$message['expediteur_email'].">\nObjet : {$message['sujet']}\nDate : {$message['recu_le']?->format('d/m/Y H:i')}\n\n{$message['corps']}";
        } elseif (preg_match('/<(html|body|table|!doctype html)\b/i', $debut) === 1) {
            $brut = MessageMime::htmlVersTexte($brut);
        }

        return $this->enTexte($nom, mb_check_encoding($brut, 'UTF-8') ? $brut : mb_convert_encoding($brut, 'UTF-8', 'Windows-1252'));
    }

    private function enTexte(string $nom, string $texte): DocumentJoint
    {
        $texte = trim((string) preg_replace(['/[^\S\n]+/u', "/\n{3,}/"], [' ', "\n\n"], mb_scrub($texte)));
        $longueur = mb_strlen($texte);

        return match (true) {
            $texte === '' => DocumentJoint::illisible($nom, 'document vide'),
            $longueur > self::TEXTE_MAX => new DocumentJoint($nom, 'texte', 'text/plain', mb_substr($texte, 0, self::TEXTE_MAX)."\n[Document coupé ici : ".self::TEXTE_MAX." caractères lus sur {$longueur}.]"),
            default => new DocumentJoint($nom, 'texte', 'text/plain', $texte),
        };
    }
}

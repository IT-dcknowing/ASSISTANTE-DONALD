<?php

namespace Modules\Assistant\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Assistant\Support\Presentation;
use Modules\Assistant\Support\TypeFichier;
use Modules\Core\Http\Middleware\EnTetesSecurite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comment un fichier s'ouvre dans le volet de droite, et la réponse qui le montre.
 * L'accès du compte se vérifie avant, dans le contrôleur.
 */
class VueFichier
{
    /** Au-delà, une page ou un document se télécharge sans aperçu (octets). */
    private const TAILLE_MAX = 15_000_000;

    /** Sons et vidéos que les navigateurs savent lire. */
    private const MEDIAS = ['mp3', 'm4a', 'wav', 'ogg', 'oga', 'opus', 'aac', 'weba', 'mp4', 'webm', 'mov', 'm4v'];

    public function __construct(private ApercuDocument $apercu) {}

    /**
     * @return ?string image, pdf, page (cadre isolé), media, ou null : téléchargement seulement
     */
    public static function de(string $nom, string $mime, ?int $taille = null): ?string
    {
        $extension = TypeFichier::extension($nom);

        return match (true) {
            in_array($mime, Presentation::IMAGES, true) => 'image',
            $extension === 'pdf' => 'pdf',
            (TypeFichier::estPage($nom) || ApercuDocument::sait($nom)) && ($taille ?? 0) <= self::TAILLE_MAX => 'page',
            in_array($extension, self::MEDIAS, true) => 'media',
            default => null,
        };
    }

    /**
     * Aperçu dans la page : image, ou page isolée fabriquée ici. Null quand ce fichier n'en a pas.
     */
    public function reponse(Request $request, string $chemin, string $nom, string $mime): ?Response
    {
        $disque = Storage::disk('local');
        $entetes = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400'];
        $vue = self::de($nom, $mime, $disque->size($chemin));

        if ($vue === 'image') {
            return $disque->response($chemin, 'apercu', ['Content-Type' => $mime] + $entetes);
        }
        if ($vue !== 'page') {
            return null;
        }

        $page = TypeFichier::estPage($nom)
            ? (string) $disque->get($chemin)
            : $this->apercu->page($disque->path($chemin), $nom) ?? view('assistant::apercu.document', ['nom' => $nom, 'corps' => '', 'classe' => 'texte', 'note' => 'Ce fichier ne se lit pas ici : il est peut-être protégé par un mot de passe ou abîmé. Téléchargez-le pour l’ouvrir.'])->render();

        // Sans accès à la session, sans programme ni réseau (voir EnTetesSecurite).
        $request->attributes->set(EnTetesSecurite::PAGE_ISOLEE, true);

        return response($page, 200, ['Content-Type' => 'text/html'.(mb_check_encoding($page, 'UTF-8') ? '; charset=UTF-8' : '')] + $entetes);
    }
}

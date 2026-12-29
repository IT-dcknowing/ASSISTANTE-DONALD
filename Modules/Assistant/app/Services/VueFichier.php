<?php

namespace Modules\Assistant\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Assistant\Support\Presentation;
use Modules\Assistant\Support\TypeFichier;
use Modules\Core\Http\Middleware\EnTetesSecurite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comment un fichier s'ouvre dans le panneau de droite, et les réponses qui le
 * servent. L'accès du compte se vérifie avant, dans le contrôleur.
 */
class VueFichier
{
    /** Au-delà, une page ou un document se télécharge sans aperçu (octets). */
    private const TAILLE_MAX = 15_000_000;

    /** Sons et vidéos que les navigateurs savent lire. */
    private const MEDIAS = ['mp3', 'm4a', 'wav', 'ogg', 'oga', 'opus', 'aac', 'weba', 'mp4', 'webm', 'mov', 'm4v'];

    /** Type réel des images, quand celui qui est annoncé ne dit rien. */
    private const TYPES_IMAGES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    /** Types qu'un navigateur pourrait interpréter : jamais annoncés tels quels au téléchargement. */
    private const ACTIFS = ['text/html', 'image/svg+xml', 'text/xml', 'application/xml', 'application/xhtml+xml'];

    public function __construct(private ApercuDocument $apercu) {}

    /**
     * @return ?string image, pdf, page (cadre isolé), media, ou null : téléchargement seulement
     */
    public static function de(string $nom, string $mime, ?int $taille = null): ?string
    {
        $extension = TypeFichier::extension($nom);

        return match (true) {
            in_array(self::type($nom, $mime), Presentation::IMAGES, true) => 'image',
            $extension === 'pdf' => 'pdf',
            (TypeFichier::estPage($nom) || ApercuDocument::sait($nom)) && ($taille ?? 0) <= self::TAILLE_MAX => 'page',
            in_array($extension, self::MEDIAS, true) => 'media',
            default => null,
        };
    }

    /**
     * Répond à une demande de fichier : « vue=1 » décrit comment l'ouvrir à droite,
     * « apercu=1 » le montre, sinon il se télécharge.
     *
     * @param  bool  $suspect  Vient d'un message suspect : la page se montre sans programmes ni liens
     */
    public function servir(Request $request, string $chemin, string $nom, string $mime, bool $suspect = false): Response
    {
        $disque = Storage::disk('local');
        abort_unless($chemin !== '' && $disque->exists($chemin), 404);

        if ($request->boolean('vue')) {
            return response()->json($this->decrire($chemin, $nom, $mime, $request->url(), $suspect));
        }
        if ($request->boolean('apercu') && ($reponse = $this->reponse($request, $chemin, $nom, $mime, $suspect)) !== null) {
            return $reponse;
        }

        return $disque->download($chemin, TypeFichier::nomSur($nom), [
            'Content-Type' => $mime === '' || in_array(strtolower($mime), self::ACTIFS, true) ? 'application/octet-stream' : $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /**
     * @return array{nom: string, vue: ?string, url: string, voir: ?string, page: ?string, programmes: bool, suspect: bool}
     */
    public function decrire(string $chemin, string $nom, string $mime, string $url, bool $suspect = false): array
    {
        $vue = self::de($nom, $mime, Storage::disk('local')->size($chemin));
        $voir = in_array($vue, ['image', 'page'], true) ? $url.'?apercu=1' : null;
        $web = $vue === 'page' && TypeFichier::estPage($nom);

        return [
            'nom' => $nom,
            'vue' => $vue,
            'url' => $url,
            'voir' => $voir,
            'page' => $web ? $voir : null,
            'programmes' => $web && ! $suspect && self::aDesProgrammes((string) Storage::disk('local')->get($chemin)),
            'suspect' => $suspect,
        ];
    }

    /**
     * Aperçu dans la page : image, ou page isolée. Null quand ce fichier n'en a pas.
     */
    public function reponse(Request $request, string $chemin, string $nom, string $mime, bool $suspect = false): ?Response
    {
        $disque = Storage::disk('local');
        $entetes = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400'];
        $vue = self::de($nom, $mime, $disque->size($chemin));

        if ($vue === 'image') {
            return $disque->response($chemin, 'apercu', ['Content-Type' => self::type($nom, $mime)] + $entetes);
        }
        if ($vue !== 'page') {
            return null;
        }

        $isolement = $suspect ? EnTetesSecurite::SANS_LIENS : true;
        if (TypeFichier::estPage($nom)) {
            $page = (string) $disque->get($chemin);
            if (! $suspect && self::aDesProgrammes($page)) {
                $isolement = EnTetesSecurite::AVEC_PROGRAMMES;
                // Un lien suivi dans le cadre y remplacerait la page par une erreur : il ne fait rien.
                $page = (string) preg_replace('/<head\b[^>]*>/i', '$0<base target="_blank">', $page, 1);
            }
        } else {
            $page = $this->apercu->page($disque->path($chemin), $nom) ?? view('assistant::apercu.document', ['nom' => $nom, 'corps' => '', 'classe' => 'texte', 'note' => 'Ce fichier ne se lit pas ici : il est peut-être protégé par un mot de passe ou abîmé. Téléchargez-le pour l’ouvrir.'])->render();
        }

        $request->attributes->set(EnTetesSecurite::PAGE_ISOLEE, $isolement);

        return response($page, 200, ['Content-Type' => 'text/html'.(mb_check_encoding($page, 'UTF-8') ? '; charset=UTF-8' : '')] + $entetes);
    }

    /**
     * Sans programme, une page garde ses liens vers l'extérieur ; avec, elle les perd (voir EnTetesSecurite).
     */
    private static function aDesProgrammes(string $page): bool
    {
        return preg_match('/<script\b|\son[a-z]+\s*=|javascript:/i', $page) === 1;
    }

    private static function type(string $nom, string $mime): string
    {
        $mime = strtolower($mime);

        return in_array($mime, ['', 'application/octet-stream', 'binary/octet-stream', 'image/jpg', 'image/pjpeg'], true) ? (self::TYPES_IMAGES[TypeFichier::extension($nom)] ?? $mime) : $mime;
    }
}

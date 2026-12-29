<?php

namespace Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Administration\Models\DriveGoogle;
use Modules\Assistant\Services\VueFichier;
use Modules\Documents\Services\LectureDrive;
use Modules\Integrations\Services\ClientGoogleDrive;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Documents des Google Drive reliés : recherche par nom, ouverture à droite. Rien n'y est modifié.
 */
class DriveController extends Controller
{
    public function index(Request $request, ClientGoogleDrive $client): View
    {
        $comptes = DriveGoogle::query()->where('actif', true)->orderBy('id')->get();
        $compte = $comptes->firstWhere('id', $request->integer('compte')) ?? $comptes->first();
        $recherche = mb_substr(trim((string) $request->string('q')), 0, 100);

        $fichiers = [];
        $erreur = null;
        if ($compte !== null) {
            try {
                $fichiers = array_values(array_filter($client->listerFichiers($compte, $recherche ?: null, 30), fn (array $f): bool => $f['type'] !== 'application/vnd.google-apps.folder'));
            } catch (Throwable $exception) {
                report($exception);
                $erreur = self::enClair($exception);
            }
        }

        return view('documents::pages.drive', compact('comptes', 'compte', 'recherche', 'fichiers', 'erreur'));
    }

    public function fichier(Request $request, DriveGoogle $drive, string $fichier, LectureDrive $lecture, VueFichier $vues): Response
    {
        abort_unless($drive->actif, 404);

        try {
            $lu = $lecture->ouvrir($drive, $fichier);
        } catch (Throwable $exception) {
            report($exception);
            abort_unless($request->boolean('vue'), 404);

            return response()->json(['nom' => 'Document Google Drive', 'vue' => null, 'url' => null, 'erreur' => self::enClair($exception)]);
        }

        return $vues->servir($request, $lu['chemin'], $lu['nom'], $lu['mime']);
    }

    private static function enClair(Throwable $exception): string
    {
        return get_class($exception) === RuntimeException::class ? $exception->getMessage() : 'Google Drive ne répond pas pour le moment. Réessayez dans un instant.';
    }
}

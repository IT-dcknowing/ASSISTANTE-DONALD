<?php

namespace Modules\Mobile\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Mobile\Models\VersionApplication;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Page publique de téléchargement de l'application Android (APK).
 * L'APK ne contient aucun secret : l'accès aux données exige une connexion.
 */
class TelechargementController extends Controller
{
    public function page(): View
    {
        return view('mobile::telecharger', ['version' => VersionApplication::courante()]);
    }

    public function fichier(): BinaryFileResponse|StreamedResponse
    {
        $version = VersionApplication::courante() ?? abort(404);
        $disque = Storage::disk(config('mobile.apk.disque', 'local'));
        abort_unless($disque->exists($version->fichier), 404);

        $version->increment('telechargements');

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $entetes = [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-transform',
            'Accept-Ranges' => 'bytes',
        ];

        $chemin = $disque->path($version->fichier);
        if (is_file($chemin)) {
            return response()->download($chemin, $version->nomFichier(), $entetes);
        }

        return $disque->download($version->fichier, $version->nomFichier(), $entetes);
    }
}

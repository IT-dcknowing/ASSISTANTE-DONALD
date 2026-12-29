<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\AppareilAlerte;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Core\Services\Alertes;
use Modules\Core\Services\PousseeWeb;

/**
 * Alertes reçues application fermée : appareils du propriétaire, essai et
 * niveau de détail affiché.
 */
class AlertesController extends Controller
{
    public function index(Request $request, Alertes $alertes, PousseeWeb $poussee): View
    {
        return view('core::pages.alertes', [
            'appareils' => AppareilAlerte::query()->where('user_id', $request->user()->id)->latest('actif_le')->get(),
            'clePublique' => $poussee->clePublique(),
            'detail' => $alertes->detailVisible(),
            'etat' => $alertes->etat(),
        ]);
    }

    public function navigateur(Request $request): JsonResponse
    {
        $octets = fn (int $attendu): Closure => function (string $champ, mixed $valeur, Closure $refuser) use ($attendu): void {
            if (! is_string($valeur) || strlen(PousseeWeb::decoder($valeur)) !== $attendu) {
                $refuser('Clé de notification invalide.');
            }
        };
        $donnees = $request->validate([
            'adresse' => ['required', 'string', 'max:1000', function (string $champ, mixed $valeur, Closure $refuser): void {
                if (! is_string($valeur) || ! PousseeWeb::adresseAcceptee($valeur)) {
                    $refuser('Ce navigateur utilise un service de notification non reconnu.');
                }
            }],
            'cle' => ['required', 'string', 'max:200', $octets(65)],
            'secret' => ['required', 'string', 'max:100', $octets(16)],
            'nom' => ['nullable', 'string', 'max:100'],
        ]);

        $appareil = AppareilAlerte::abonnerNavigateur($request->user(), (string) ($donnees['nom'] ?? ''), $donnees['adresse'], $donnees['cle'], $donnees['secret']);
        if ($appareil->wasRecentlyCreated) {
            AuditLog::noter('alertes.appareil_ajoute', $appareil, ['type' => $appareil->type, 'nom' => $appareil->nom]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Jeton remis à l'application Android, qui le range dans son coffre chiffré.
     */
    public function android(Request $request): JsonResponse
    {
        $nom = (string) ($request->validate(['nom' => ['nullable', 'string', 'max:100']])['nom'] ?? '');
        [$appareil, $jeton] = AppareilAlerte::emettrePourAndroid($request->user(), $nom ?: 'Application Android');
        AuditLog::noter('alertes.appareil_ajoute', $appareil, ['type' => $appareil->type, 'nom' => $appareil->nom]);

        return response()->json(['jeton' => $jeton, 'chemin' => route('api.v1.alertes', absolute: false)])->header('Cache-Control', 'no-store');
    }

    public function essai(Request $request): RedirectResponse
    {
        $request->user()->notify(new RappelAutonomeNotification(
            'Essai réussi',
            'Donalde peut vous prévenir ici, même quand l’application est fermée.',
            'essai',
            route('core.alertes'),
            alerte: true,
            discret: 'Essai réussi : Donalde peut vous prévenir ici',
        ));

        return back()->with('succes', 'Alerte d’essai envoyée. Sur l’application Android, elle arrive au prochain passage (15 minutes au plus si le téléphone est réveillé).');
    }

    public function detail(Request $request): RedirectResponse
    {
        $visible = $request->boolean('detail');
        Setting::ecrire('alertes.detail', $visible);
        AuditLog::noter('reglages.modifies', null, ['alertes.detail' => $visible]);

        return back()->with('succes', $visible ? 'Le détail s’affichera dans les notifications du navigateur.' : 'Les notifications du navigateur resteront discrètes.');
    }

    public function destroy(Request $request, int $appareil): RedirectResponse
    {
        $cible = AppareilAlerte::query()->where('user_id', $request->user()->id)->findOrFail($appareil);
        AuditLog::noter('alertes.appareil_retire', $cible, ['type' => $cible->type, 'nom' => $cible->nom]);
        $cible->delete();

        return back()->with('succes', 'Cet appareil ne recevra plus d’alertes.');
    }
}

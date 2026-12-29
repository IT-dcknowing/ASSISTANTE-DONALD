<?php

namespace Modules\Mobile\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Core\Models\AuditLog;
use Modules\Core\Services\CodeParMail;
use Modules\Mobile\Http\Middleware\AuthentifierJetonMobile;
use Modules\Mobile\Http\Resources\UtilisateurResource;
use Modules\Mobile\Models\JetonMobile;

/**
 * Connexion de l'application mobile : mêmes règles que le web (limitation par
 * adresse + IP, temps constant, double authentification), puis jeton d'appareil.
 */
class AuthentificationController extends Controller
{
    private const TENTATIVES = 5;

    private const ESSAIS_DOUBLE_AUTH = 5;

    public function connexion(Request $request, CodeParMail $codes): JsonResponse
    {
        $donnees = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'appareil' => ['required', 'string', 'max:100'],
        ]);

        $cle = 'connexion|'.Str::lower($donnees['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($cle, self::TENTATIVES)) {
            AuditLog::noter('securite.connexion_bloquee', details: ['email' => $donnees['email'], 'canal' => 'mobile'], acteur: 'systeme');

            return response()->json(['message' => 'Trop de tentatives. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.'], 429);
        }

        $utilisateur = User::query()->where('email', $donnees['email'])->first();
        if (! Hash::check($donnees['password'], $utilisateur->password ?? self::empreinteLeurre()) || ! $utilisateur->actif) {
            RateLimiter::hit($cle, 900);
            AuditLog::noter('securite.connexion_echouee', details: ['email' => $donnees['email'], 'canal' => 'mobile'], acteur: 'systeme');

            return response()->json(['message' => 'Identifiants incorrects.'], 422);
        }
        RateLimiter::clear($cle);

        if ($utilisateur->doubleAuthActive()) {
            $envoi = $utilisateur->codeMailActif() ? $codes->envoyer($utilisateur, (string) $utilisateur->code_mail_adresse) : null;

            return response()->json([
                'double_auth' => true,
                'defi' => Crypt::encryptString(json_encode(['id' => $utilisateur->id, 'expire' => now()->addMinutes($envoi !== null ? CodeParMail::MINUTES : 5)->timestamp, 'appareil' => $donnees['appareil']])),
                'message' => $envoi['message'] ?? 'Saisissez le code de votre application d’authentification.',
            ]);
        }

        return $this->emettre($request, $utilisateur, $donnees['appareil']);
    }

    public function doubleAuth(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'defi' => ['required', 'string', 'max:2000'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        try {
            $defi = json_decode(Crypt::decryptString($donnees['defi']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $defi = null;
        }

        $utilisateur = is_array($defi) && ($defi['expire'] ?? 0) >= time()
            ? User::query()->where('actif', true)->find($defi['id'] ?? 0)
            : null;
        if ($utilisateur === null) {
            return response()->json(['message' => 'Délai dépassé, reconnectez-vous.'], 401);
        }

        $cle = 'connexion-2fa|'.$utilisateur->id;
        if (RateLimiter::tooManyAttempts($cle, self::ESSAIS_DOUBLE_AUTH)) {
            return response()->json(['message' => 'Trop de codes erronés. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.'], 429);
        }

        if (! $utilisateur->verifierDoubleAuth($donnees['code'])) {
            RateLimiter::hit($cle, 900);
            AuditLog::noter('securite.double_auth_echouee', $utilisateur, ['canal' => 'mobile'], acteur: 'systeme');

            return response()->json(['message' => 'Code invalide.'], 422);
        }
        RateLimiter::clear($cle);

        return $this->emettre($request, $utilisateur, (string) $defi['appareil']);
    }

    public function moi(Request $request): UtilisateurResource
    {
        return new UtilisateurResource($request->user());
    }

    public function deconnexion(Request $request): JsonResponse
    {
        $jeton = $request->attributes->get(AuthentifierJetonMobile::ATTRIBUT);
        AuditLog::noter('securite.deconnexion', $request->user(), ['canal' => 'mobile', 'appareil' => $jeton->appareil]);
        $jeton->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    private function emettre(Request $request, User $utilisateur, string $appareil): JsonResponse
    {
        [$jeton, $clair] = JetonMobile::emettre($utilisateur, $appareil, $request->ip());
        $utilisateur->forceFill(['derniere_connexion_at' => now()])->save();
        AuditLog::noter('securite.connexion', $utilisateur, ['canal' => 'mobile', 'appareil' => $jeton->appareil]);

        return response()->json([
            'jeton' => $clair,
            'type' => 'Bearer',
            'expire_le' => $jeton->expire_at->toIso8601String(),
            'utilisateur' => new UtilisateurResource($utilisateur),
        ], 201);
    }

    private static function empreinteLeurre(): string
    {
        static $empreinte = null;

        return $empreinte ??= Hash::make(Str::random(32));
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Porte d'entrée de Donalde. Réglages : config/donalde.php.
 *
 * L'identifiant du compte n'ouvre rien : c'est le jeton qui ouvre. Et quel que soit
 * le rôle de ce compte, administrateur compris, seules les actions listées dans
 * « droits » passent, et seulement par les adresses de routes/donalde.php.
 */
class AccesDonalde
{
    public function handle(Request $request, Closure $next, string $droit): Response
    {
        $empreinte = (string) config('donalde.empreinte');
        $jeton = (string) $request->bearerToken();

        if (strlen($empreinte) !== 64 || $jeton === '' || ! hash_equals(strtolower($empreinte), hash('sha256', $jeton))) {
            return $this->refuser($request, 401, 'jeton refusé');
        }

        $expire = (string) config('donalde.expire_le');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $expire) !== 1 || now()->toDateString() > $expire) {
            return $this->refuser($request, 401, 'jeton expiré');
        }

        // L'adresse vue par le serveur, pas celle annoncée dans un en-tête (falsifiable).
        $ips = (array) config('donalde.ips');
        if ($ips !== [] && ! in_array((string) $request->server('REMOTE_ADDR'), $ips, true)) {
            return $this->refuser($request, 403, 'adresse non autorisée');
        }

        if (! in_array($droit, (array) config('donalde.droits'), true)) {
            return $this->refuser($request, 403, "droit « {$droit} » non accordé");
        }

        $compte = User::withoutGlobalScopes()->find((int) config('donalde.utilisateur'));
        if ($compte === null || $compte->status !== 'active' || empty($compte->company_id)
            || ! $compte->roles()->whereIn('name', ['admin', 'employee'])->exists()) {
            return $this->refuser($request, 403, 'compte absent, inactif, sans société ou client');
        }

        // Le compte ne sert que le temps de cette requête : aucune session n'est ouverte.
        Auth::shouldUse('web');
        Auth::setUser($compte);

        // Sans session, TaskFlow vérifierait ses migrations à chaque appel, et les lancerait.
        session(['check_migrate_status' => 'Good']);

        try {
            $reponse = $next($request);
        } finally {
            session()->forget(['user', 'company', 'user_roles', 'check_migrate_status']);
            Auth::forgetUser();
        }

        // Qui, quoi, résultat : jamais le contenu ni le jeton.
        Log::info('donalde.acces', [
            'methode' => $request->method(),
            'chemin' => $request->path(),
            'ip' => $request->ip(),
            'statut' => $reponse->getStatusCode(),
        ]);

        return $reponse;
    }

    private function refuser(Request $request, int $code, string $raison): Response
    {
        Log::warning('donalde.refus', ['raison' => $raison, 'chemin' => $request->path(), 'ip' => $request->ip()]);

        return response()->json(['message' => 'Accès refusé.'], $code);
    }
}

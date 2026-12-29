<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Modules\Core\Models\AppareilAlerte;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Totp;

/**
 * Sécurité du compte : double authentification, codes de secours,
 * appareils connectés, historique des connexions.
 */
class SecuriteController extends Controller
{
    public function index(Request $request): View
    {
        $utilisateur = $request->user();

        $sessions = config('session.driver') === 'database'
            ? DB::table(config('session.table', 'sessions'))
                ->where('user_id', $utilisateur->id)
                ->orderByDesc('last_activity')
                ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
                ->map(fn (object $s): array => [
                    'courante' => $s->id === $request->session()->getId(),
                    'ip' => $s->ip_address,
                    'appareil' => self::appareil((string) $s->user_agent),
                    'activite' => Carbon::createFromTimestamp($s->last_activity),
                ])
            : collect();

        return view('core::pages.securite', [
            'utilisateur' => $utilisateur,
            'secret' => $utilisateur->doubleAuthEnAttente() ? $utilisateur->two_factor_secret : null,
            'uri' => $utilisateur->doubleAuthEnAttente() ? Totp::uri($utilisateur->two_factor_secret, $utilisateur->email) : null,
            'codes' => $request->session()->get('codes_secours'),
            'sessions' => $sessions,
            'evenements' => AuditLog::query()
                ->where('user_id', $utilisateur->id)
                ->where('action', 'like', 'securite.%')
                ->latest('id')->limit(12)->get(),
        ]);
    }

    public function changerMotDePasse(Request $request): RedirectResponse
    {
        $request->validate([
            'mot_de_passe_actuel' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:mot_de_passe_actuel', Password::min(12)->mixedCase()->numbers()->uncompromised()],
        ], [], ['mot_de_passe_actuel' => 'mot de passe actuel', 'password' => 'nouveau mot de passe']);

        $request->user()->forceFill([
            'password' => $request->input('password'),
            'remember_token' => Str::random(60),
        ])->save();
        $request->session()->regenerate();
        AuditLog::noter('securite.mot_de_passe_modifie', $request->user());

        return back()->with('succes', 'Mot de passe modifié.');
    }

    public function preparer(Request $request): RedirectResponse
    {
        $request->user()->preparerDoubleAuth();

        return redirect()->route('core.securite');
    }

    public function confirmer(Request $request): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:10']])['code'];
        $codes = $request->user()->confirmerDoubleAuth($code);

        if ($codes === null) {
            return back()->withErrors(['code' => 'Code invalide. Vérifiez l’heure de votre téléphone et réessayez.']);
        }

        AuditLog::noter('securite.double_auth_activee', $request->user());

        return redirect()->route('core.securite')->with('codes_secours', $codes)->with('succes', 'Double authentification activée.');
    }

    public function regenererCodes(Request $request): RedirectResponse
    {
        $codes = $request->user()->regenererCodesSecours();
        AuditLog::noter('securite.codes_secours_regeneres', $request->user());

        return redirect()->route('core.securite')->with('codes_secours', $codes);
    }

    public function desactiver(Request $request): RedirectResponse
    {
        $request->user()->desactiverDoubleAuth();
        AuditLog::noter('securite.double_auth_desactivee', $request->user());

        return redirect()->route('core.securite')->with('alerte', 'Double authentification désactivée.');
    }

    public function deconnecterAutres(Request $request): RedirectResponse
    {
        $utilisateur = $request->user();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $utilisateur->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        AppareilAlerte::query()->where('user_id', $utilisateur->id)->delete();
        $utilisateur->forceFill(['remember_token' => Str::random(60)])->save();
        AuditLog::noter('securite.autres_appareils_deconnectes', $utilisateur);

        return back()->with('succes', 'Les autres appareils ont été déconnectés. Réactivez les alertes sur ceux que vous gardez.');
    }

    private static function appareil(string $agent): string
    {
        $systeme = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Appareil',
        };
        $navigateur = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'navigateur',
        };

        return "{$navigateur} · {$systeme}";
    }
}

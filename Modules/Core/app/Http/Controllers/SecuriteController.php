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
use Modules\Core\Services\CodeParMail;
use Modules\Core\Support\Totp;

/**
 * Sécurité du compte : double authentification, codes de secours,
 * appareils connectés, historique des connexions.
 */
class SecuriteController extends Controller
{
    private const ESSAI_MAIL = 'securite.essai_code_mail';

    public function index(Request $request, CodeParMail $envoiCodes): View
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
            'codeMailPret' => $envoiCodes->estPret(),
            'essaiVers' => $request->session()->get(self::ESSAI_MAIL),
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
        $request->user()->desactiverApplication();
        AuditLog::noter('securite.double_auth_desactivee', $request->user());

        return redirect()->route('core.securite')->with('alerte', 'Application d’authentification retirée.');
    }

    /**
     * Envoie un code d'essai : l'activation n'est possible qu'une fois ce code reçu et recopié.
     */
    public function essayerCodeMail(Request $request, CodeParMail $codes): RedirectResponse
    {
        $adresse = mb_strtolower(trim($request->validate(['adresse' => ['required', 'email', 'max:180']], [], ['adresse' => 'adresse'])['adresse']));
        $envoi = $codes->envoyer($request->user(), $adresse, CodeParMail::ESSAI);
        if ($envoi['ok']) {
            $request->session()->put(self::ESSAI_MAIL, $adresse);
        }

        return redirect()->route('core.securite')->withInput()->with($envoi['ok'] ? 'succes' : 'alerte', $envoi['message']);
    }

    public function activerCodeMail(Request $request, CodeParMail $codes): RedirectResponse
    {
        $code = $request->validate(['code_mail' => ['required', 'string', 'max:10']], [], ['code_mail' => 'code'])['code_mail'];
        $adresse = $codes->verifier($request->user(), $code, CodeParMail::ESSAI);
        if ($adresse === null) {
            return redirect()->route('core.securite')->withErrors(['code_mail' => 'Code faux ou périmé. Vérifiez le dernier mail reçu, ou renvoyez un essai.']);
        }

        $request->session()->forget(self::ESSAI_MAIL);
        $secours = $request->user()->activerCodeMail($adresse);
        AuditLog::noter('securite.code_mail_active', $request->user());

        return redirect()->route('core.securite')->with('codes_secours', $secours)
            ->with('succes', 'À la prochaine connexion, un code partira vers '.$adresse.'.'.($secours === null ? '' : ' Notez vos codes de secours avant de quitter cette page.'));
    }

    public function desactiverCodeMail(Request $request): RedirectResponse
    {
        $request->user()->desactiverCodeMail();
        $request->session()->forget(self::ESSAI_MAIL);
        AuditLog::noter('securite.code_mail_desactive', $request->user());

        return redirect()->route('core.securite')->with('alerte', 'Le code par mail est désactivé.');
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

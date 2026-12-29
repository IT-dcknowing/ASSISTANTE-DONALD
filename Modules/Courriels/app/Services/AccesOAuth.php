<?php

namespace Modules\Courriels\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Support\Fournisseur;
use RuntimeException;

/**
 * Jeton d'accès d'une boîte Google ou Microsoft, obtenu avec l'autorisation
 * gardée en base. Une autorisation que le fournisseur refuse définitivement
 * donne AccesRefuse : il faut reconnecter le compte.
 */
class AccesOAuth
{
    public const GOOGLE_JETONS = 'https://oauth2.googleapis.com/token';

    /** Autorisation expirée, retirée ou à redonner par la personne elle-même. */
    private const REFUS_DEFINITIFS = ['invalid_grant', 'interaction_required', 'consent_required', 'login_required'];

    public function jeton(BoiteMailConfig $boite): string
    {
        $cle = $this->cle($boite);
        $garde = Cache::get($cle);
        if (is_string($garde)) {
            return Crypt::decryptString($garde);
        }

        $microsoft = $boite->fournisseur === Fournisseur::MICROSOFT;
        try {
            $reponse = Http::asForm()->timeout(20)->post($microsoft ? self::microsoft($boite->identifiant, 'token') : self::GOOGLE_JETONS, array_filter([
                'client_id' => config($microsoft ? 'courriels.microsoft.client_id' : 'agenda.google.client_id'),
                'client_secret' => config($microsoft ? 'courriels.microsoft.client_secret' : 'agenda.google.client_secret'),
                'refresh_token' => $boite->oauth_refresh_token,
                'grant_type' => 'refresh_token',
                'scope' => $microsoft ? config('courriels.microsoft.acces') : null,
            ]));
        } catch (ConnectionException) {
            throw new RuntimeException(Fournisseur::libelle($boite->fournisseur).' ne répond pas pour le moment.');
        }

        $jeton = $reponse->json('access_token');
        if ($reponse->failed() || ! is_string($jeton) || $jeton === '') {
            $code = (string) $reponse->json('error');
            if (in_array($code, self::REFUS_DEFINITIFS, true)) {
                throw new AccesRefuse(Fournisseur::libelle($boite->fournisseur).' n’accepte plus l’autorisation de ce compte.');
            }

            throw new RuntimeException(match ($code) {
                'invalid_client', 'unauthorized_client' => 'L’application '.Fournisseur::libelle($boite->fournisseur).' est mal réglée (identifiant ou secret) : voir la console, Connexions.',
                default => Fournisseur::libelle($boite->fournisseur)." n’a pas donné d’accès (réponse {$reponse->status()}).",
            });
        }

        // Microsoft donne une nouvelle autorisation à chaque usage : la dernière prolonge la connexion.
        $suivante = $reponse->json('refresh_token');
        if (is_string($suivante) && $suivante !== '' && $suivante !== $boite->oauth_refresh_token) {
            $boite->forceFill(['oauth_refresh_token' => $suivante])->saveQuietly();
        }

        // En mode Test, Google peut dire combien de temps l'autorisation tiendra encore ; s'il ne dit rien, on ne suppose rien.
        $fin = self::finAnnoncee($reponse->json('refresh_token_expires_in'));
        if ($fin !== null && ($boite->oauth_expire_le === null || $fin->diffInMinutes($boite->oauth_expire_le, true) > 60)) {
            $boite->forceFill(['oauth_expire_le' => $fin])->saveQuietly();
        }

        Cache::put($this->cle($boite), Crypt::encryptString($jeton), max(60, (int) $reponse->json('expires_in', 3600) - 600));

        return $jeton;
    }

    public static function finAnnoncee(mixed $secondes): ?Carbon
    {
        return is_numeric($secondes) && (int) $secondes > 0 ? now()->addSeconds((int) $secondes) : null;
    }

    public function oublier(BoiteMailConfig $boite): void
    {
        Cache::forget($this->cle($boite));
    }

    /**
     * Adresses personnelles (Hotmail, Outlook.com) : guichet « consumers » ; autres : « organizations ».
     */
    public static function microsoft(string $adresse, string $action): string
    {
        $guichet = Fournisseur::estMicrosoftPersonnel($adresse) ? 'consumers' : 'organizations';

        return "https://login.microsoftonline.com/{$guichet}/oauth2/v2.0/{$action}";
    }

    /**
     * La clé suit l'autorisation : un compte reconnecté n'utilise pas l'accès du précédent.
     */
    private function cle(BoiteMailConfig $boite): string
    {
        return 'courriels.jeton.'.$boite->id.'.'.sha1((string) $boite->oauth_refresh_token);
    }
}

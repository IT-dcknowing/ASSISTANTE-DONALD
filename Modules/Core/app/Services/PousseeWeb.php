<?php

namespace Modules\Core\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\AppareilAlerte;
use Modules\Core\Models\Setting;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Notifications web (navigateur et application installée), sans compte externe.
 *
 * Le contenu est chiffré de bout en bout pour l'appareil (RFC 8291, aes128gcm) :
 * le service du navigateur (Google, Mozilla, Apple) le transporte sans pouvoir le
 * lire. Donalde s'identifie auprès de lui avec sa propre paire de clés (VAPID,
 * RFC 8292), créée au premier usage et gardée chiffrée dans les réglages.
 */
class PousseeWeb
{
    public const ENVOYE = 'envoye';

    /** L'abonnement n'existe plus : l'appareil est à oublier. */
    public const EXPIRE = 'expire';

    public const ECHEC = 'echec';

    private const REGLAGE_CLES = 'alertes.vapid';

    /** En-tête DER d'une clé publique P-256, suivi du point non compressé. */
    private const DER_PUBLIQUE = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * Clé publique à donner au navigateur qui s'abonne.
     */
    public function clePublique(): string
    {
        return $this->cles()['publique'];
    }

    /**
     * L'adresse vient du navigateur : le serveur n'écrit qu'aux services connus.
     */
    public static function adresseAcceptee(string $adresse): bool
    {
        $morceaux = parse_url($adresse);
        if (($morceaux['scheme'] ?? '') !== 'https' || isset($morceaux['port']) || isset($morceaux['user'])) {
            return false;
        }
        $hote = strtolower($morceaux['host'] ?? '');

        foreach ((array) config('core.alertes.services') as $service) {
            if ($hote === $service || str_ends_with($hote, '.'.$service)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $contenu
     * @param  int  $duree  secondes pendant lesquelles le service garde le message si l'appareil est éteint
     */
    public function envoyer(AppareilAlerte $appareil, array $contenu, int $duree, bool $urgent, ?string $sujet = null): string
    {
        $adresse = (string) $appareil->adresse;
        if (! self::adresseAcceptee($adresse)) {
            return self::EXPIRE;
        }

        $corps = $this->chiffrer(
            json_encode($contenu, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            self::decoder((string) $appareil->cle_publique),
            self::decoder((string) $appareil->secret),
        );

        try {
            $reponse = Http::withHeaders(array_filter([
                'Authorization' => $this->autorisation($adresse),
                'Content-Encoding' => 'aes128gcm',
                'TTL' => (string) $duree,
                'Urgency' => $urgent ? 'high' : 'normal',
                'Topic' => $sujet !== null ? substr(self::encoder(hash('sha256', $sujet, true)), 0, 32) : null,
            ]))
                ->withBody($corps, 'application/octet-stream')
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout(4)->timeout(8)
                ->post($adresse);
        } catch (ConnectionException) {
            Log::warning('Alertes : service de notification injoignable', ['appareil' => $appareil->id]);

            return self::ECHEC;
        }

        if ($reponse->successful()) {
            return self::ENVOYE;
        }
        if (in_array($reponse->status(), [404, 410], true)) {
            return self::EXPIRE;
        }
        Log::warning('Alertes : notification refusée', ['appareil' => $appareil->id, 'statut' => $reponse->status()]);

        return self::ECHEC;
    }

    /**
     * Chiffrement RFC 8291. La paire éphémère et le sel ne sont fournis que par
     * le test, qui rejoue l'exemple de la norme.
     */
    public function chiffrer(string $clair, string $clePubliqueAppareil, string $secretAppareil, ?OpenSSLAsymmetricKey $ephemere = null, ?string $sel = null): string
    {
        if (strlen($clePubliqueAppareil) !== 65 || $clePubliqueAppareil[0] !== "\x04" || strlen($secretAppareil) !== 16) {
            throw new RuntimeException('Clés de notification invalides.');
        }

        $ephemere ??= self::nouvellePaire();
        $sel ??= random_bytes(16);
        $clePubliqueServeur = self::pointPublic($ephemere);

        $partage = openssl_pkey_derive(self::clePubliqueDepuisPoint($clePubliqueAppareil), $ephemere, 32);
        if ($partage === false) {
            throw new RuntimeException('Échange de clés impossible.');
        }

        $ikm = hash_hkdf('sha256', $partage, 32, "WebPush: info\0".$clePubliqueAppareil.$clePubliqueServeur, $secretAppareil);
        $cle = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sel);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sel);

        // Un seul bloc : le texte, puis le marqueur de fin.
        $chiffre = openssl_encrypt($clair."\x02", 'aes-128-gcm', $cle, OPENSSL_RAW_DATA, $nonce, $etiquette);
        if ($chiffre === false) {
            throw new RuntimeException('Chiffrement impossible.');
        }

        return $sel.pack('N', 4096).chr(strlen($clePubliqueServeur)).$clePubliqueServeur.$chiffre.$etiquette;
    }

    /**
     * Jeton signé (ES256) qui prouve au service que le message vient bien de Donalde.
     */
    private function autorisation(string $adresse): string
    {
        $cles = $this->cles();
        $morceaux = parse_url($adresse);

        $jeton = self::encoder((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            .'.'.self::encoder((string) json_encode([
                'aud' => $morceaux['scheme'].'://'.$morceaux['host'],
                'exp' => now()->addHours(12)->timestamp,
                'sub' => (string) config('app.url'),
            ], JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($jeton, $signature, $cles['privee'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signature impossible.');
        }

        return 'vapid t='.$jeton.'.'.self::encoder(self::signatureBrute($signature)).', k='.$cles['publique'];
    }

    /**
     * @return array{publique: string, privee: string}
     */
    private function cles(): array
    {
        return $this->lireCles() ?? Cache::lock('alertes-cles', 10)->block(5, function (): array {
            if ($cles = $this->lireCles()) {
                return $cles;
            }

            $paire = self::nouvellePaire();
            openssl_pkey_export($paire, $privee);
            $publique = self::encoder(self::pointPublic($paire));
            Setting::ecrire(self::REGLAGE_CLES, ['publique' => $publique, 'privee' => Crypt::encryptString($privee)]);

            return ['publique' => $publique, 'privee' => $privee];
        });
    }

    /**
     * @return array{publique: string, privee: string}|null
     */
    private function lireCles(): ?array
    {
        $cles = Setting::lire(self::REGLAGE_CLES);
        if (! is_array($cles) || ! isset($cles['publique'], $cles['privee'])) {
            return null;
        }

        try {
            return ['publique' => $cles['publique'], 'privee' => Crypt::decryptString($cles['privee'])];
        } catch (DecryptException) {
            // APP_KEY changée : nouvelle paire, les navigateurs devront se réabonner.
            return null;
        }
    }

    private static function nouvellePaire(): OpenSSLAsymmetricKey
    {
        $paire = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($paire === false) {
            throw new RuntimeException('Création de clés impossible (extension OpenSSL).');
        }

        return $paire;
    }

    private static function pointPublic(OpenSSLAsymmetricKey $paire): string
    {
        $ec = openssl_pkey_get_details($paire)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function clePubliqueDepuisPoint(string $point): OpenSSLAsymmetricKey
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::DER_PUBLIQUE).$point), 64, "\n").'-----END PUBLIC KEY-----';
        $cle = openssl_pkey_get_public($pem);
        if ($cle === false) {
            throw new RuntimeException('Clé publique de l’appareil invalide.');
        }

        return $cle;
    }

    /**
     * OpenSSL signe au format DER ; le jeton attend r et s côte à côte (64 octets).
     */
    private static function signatureBrute(string $der): string
    {
        $position = 2;
        $brute = '';
        for ($i = 0; $i < 2; $i++) {
            $longueur = ord($der[$position + 1]);
            $entier = ltrim(substr($der, $position + 2, $longueur), "\0");
            $brute .= str_pad($entier, 32, "\0", STR_PAD_LEFT);
            $position += 2 + $longueur;
        }

        return $brute;
    }

    public static function encoder(string $octets): string
    {
        return rtrim(strtr(base64_encode($octets), '+/', '-_'), '=');
    }

    public static function decoder(string $texte): string
    {
        return (string) base64_decode(strtr($texte, '-_', '+/'), true);
    }
}

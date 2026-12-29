<?php

namespace Modules\Core\Support;

/**
 * Mots de passe à usage unique basés sur le temps (RFC 6238), compatibles avec
 * Google Authenticator, Microsoft Authenticator, 1Password, Aegis…
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIODE = 30;

    public static function genererSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    public static function pasCourant(?int $horodatage = null): int
    {
        return intdiv($horodatage ?? time(), self::PERIODE);
    }

    public static function code(string $secret, int $pas): string
    {
        $hmac = hash_hmac('sha1', pack('J', $pas), self::decoderBase32($secret), true);
        $decalage = ord($hmac[19]) & 0x0F;
        $valeur = ((ord($hmac[$decalage]) & 0x7F) << 24)
            | ((ord($hmac[$decalage + 1]) & 0xFF) << 16)
            | ((ord($hmac[$decalage + 2]) & 0xFF) << 8)
            | (ord($hmac[$decalage + 3]) & 0xFF);

        return str_pad((string) ($valeur % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Pas de temps accepté (± 1 période de tolérance), ou null si le code est faux
     * ou déjà utilisé (pas inférieur ou égal au dernier accepté).
     */
    public static function verifier(string $secret, string $code, ?int $dernierPas = null): ?int
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== 6) {
            return null;
        }

        $courant = self::pasCourant();
        foreach ([$courant, $courant - 1, $courant + 1] as $pas) {
            if (($dernierPas === null || $pas > $dernierPas) && hash_equals(self::code($secret, $pas), $code)) {
                return $pas;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $compte, string $emetteur = 'Donalde'): string
    {
        return 'otpauth://totp/'.rawurlencode($emetteur.':'.$compte).'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $emetteur,
            'algorithm' => 'SHA1',
            'digits' => 6,
            'period' => self::PERIODE,
        ]);
    }

    private static function base32(string $octets): string
    {
        $bits = '';
        foreach (str_split($octets) as $octet) {
            $bits .= str_pad(decbin(ord($octet)), 8, '0', STR_PAD_LEFT);
        }

        $resultat = '';
        foreach (str_split($bits, 5) as $bloc) {
            $resultat .= self::ALPHABET[bindec(str_pad($bloc, 5, '0'))];
        }

        return $resultat;
    }

    private static function decoderBase32(string $texte): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($texte, '='))) as $caractere) {
            $position = strpos(self::ALPHABET, $caractere);
            if ($position !== false) {
                $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
            }
        }

        $octets = '';
        foreach (str_split($bits, 8) as $bloc) {
            if (strlen($bloc) === 8) {
                $octets .= chr(bindec($bloc));
            }
        }

        return $octets;
    }
}

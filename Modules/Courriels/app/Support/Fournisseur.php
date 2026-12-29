<?php

namespace Modules\Courriels\Support;

/**
 * Chez qui se trouve une adresse, et avec quel serveur la lire.
 */
class Fournisseur
{
    public const GOOGLE = 'google';

    public const MICROSOFT = 'microsoft';

    /** Boîte classique ouverte avec son mot de passe (cPanel, autre hébergeur). */
    public const MOT_DE_PASSE = 'dck';

    private const DOMAINES_GOOGLE = ['gmail.com', 'googlemail.com'];

    public static function domaine(string $adresse): string
    {
        return mb_strtolower(trim((string) substr((string) strrchr($adresse, '@'), 1)));
    }

    /**
     * Adresse personnelle Microsoft (Hotmail, Outlook.com, Live, MSN) ?
     */
    public static function estMicrosoftPersonnel(string $adresse): bool
    {
        return preg_match('/^(hotmail|outlook|live|msn|passport)\.[a-z.]+$/', self::domaine($adresse)) === 1;
    }

    /**
     * Fournisseur certain d'après l'adresse, ou d'après les serveurs MX du
     * domaine quand ils désignent Google ou Microsoft ; sinon boîte à mot de passe.
     *
     * @param  list<string>  $mx
     */
    public static function de(string $adresse, array $mx = []): string
    {
        $serveurs = mb_strtolower(implode(' ', $mx));

        return match (true) {
            in_array(self::domaine($adresse), self::DOMAINES_GOOGLE, true) => self::GOOGLE,
            self::estMicrosoftPersonnel($adresse) => self::MICROSOFT,
            preg_match('/\b(google|googlemail)\.com\b/', $serveurs) === 1 => self::GOOGLE,
            str_contains($serveurs, 'protection.outlook.com') => self::MICROSOFT,
            default => self::MOT_DE_PASSE,
        };
    }

    /**
     * Serveur de lecture : certain chez Google et Microsoft, seulement probable ailleurs.
     */
    public static function serveur(string $fournisseur, string $adresse): string
    {
        return match ($fournisseur) {
            self::GOOGLE => 'imap.gmail.com',
            self::MICROSOFT => 'outlook.office365.com',
            default => 'mail.'.self::domaine($adresse),
        };
    }

    /**
     * Serveurs à essayer pour une boîte à mot de passe. Seulement des noms du
     * domaine de l'adresse : le mot de passe ne part jamais chez un tiers deviné.
     *
     * @return list<string>
     */
    public static function serveursProbables(string $adresse): array
    {
        $domaine = self::domaine($adresse);

        return ["mail.{$domaine}", $domaine, "imap.{$domaine}"];
    }

    public static function libelle(string $fournisseur): string
    {
        return match ($fournisseur) {
            self::GOOGLE => 'Google',
            self::MICROSOFT => 'Microsoft',
            default => 'Mot de passe',
        };
    }

    /**
     * L'application Google ou Microsoft est-elle réglée ? Sans elle, le bouton de connexion ne mène nulle part.
     */
    public static function estRegle(string $fournisseur): bool
    {
        $config = match ($fournisseur) {
            self::GOOGLE => 'agenda.google',
            self::MICROSOFT => 'courriels.microsoft',
            default => null,
        };

        return $config === null || (filled(config("{$config}.client_id")) && filled(config("{$config}.client_secret")));
    }

    /**
     * Même compte ? Gmail ignore les points et ce qui suit « + ».
     */
    public static function memeAdresse(string $a, string $b): bool
    {
        return self::normaliser($a) === self::normaliser($b);
    }

    public static function normaliser(string $adresse): string
    {
        $adresse = mb_strtolower(trim($adresse));
        $domaine = self::domaine($adresse);
        if (! in_array($domaine, self::DOMAINES_GOOGLE, true)) {
            return $adresse;
        }

        return str_replace('.', '', (string) preg_replace('/\+.*$/', '', (string) strstr($adresse, '@', true))).'@gmail.com';
    }
}

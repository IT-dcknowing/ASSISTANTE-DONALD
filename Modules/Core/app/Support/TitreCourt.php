<?php

namespace Modules\Core\Support;

/**
 * Titre qui tient sur une ligne, tiré d'un texte dicté ou recopié trop long.
 * Le texte entier n'est jamais perdu : il reste dans la fiche de l'élément.
 */
final class TitreCourt
{
    public const LONGUEUR = 60;

    /** Fin de proposition : ce qui suit précise, et se lit dans le détail. */
    private const COUPES = '/\s*(?:[;:(\n]|[.?!](?=\s)|,(?=\s)|\s[–—-](?=\s))/u';

    /** Mots qui ne finissent pas un titre. */
    private const LIAISONS = '/[\s,;:–—-]+(?:(?:\p{L}{1,2}|qu|jusqu|lorsqu)[’\']|(?:le|la|les|un|une|des|du|de|au|aux|à|a|et|ou|en|par|pour|sur|dans|avec|sans|chez|vers|que|qui|son|sa|ses|leur|leurs|ce|cet|cette|ces|afin|dont|est)\b)?[\s,;:–—-]*$/iu';

    /**
     * Titre en tête de fiche : entier tant qu'il se lit, la place n'y manque pas.
     */
    public static function deFiche(string $texte): string
    {
        return self::de($texte, 120);
    }

    public static function de(string $texte, int $longueur = self::LONGUEUR): string
    {
        $texte = trim((string) preg_replace('/[^\S\n]+/u', ' ', $texte));
        if (! str_contains($texte, "\n") && mb_strlen($texte) <= $longueur) {
            return $texte;
        }

        // Une première proposition qui se suffit à elle-même fait un titre entier, sans points de suspension.
        preg_match_all(self::COUPES, $texte, $coupes, PREG_OFFSET_CAPTURE);
        $entier = null;
        foreach ($coupes[0] as [, $position]) {
            $debut = substr($texte, 0, $position);
            if (mb_strlen($debut) > $longueur) {
                break;
            }
            if (mb_strlen($debut) >= 14) {
                $entier = $debut;
            }
        }
        if ($entier !== null) {
            return trim($entier);
        }

        $debut = mb_substr(str_replace("\n", ' ', $texte), 0, $longueur);
        $espace = mb_strrpos($debut, ' ');
        if ($espace !== false && $espace > $longueur / 2) {
            $debut = mb_substr($debut, 0, $espace);
        }
        do {
            $avant = $debut;
            $debut = (string) preg_replace(self::LIAISONS, '', $avant);
        } while ($debut !== $avant && mb_strlen($debut) > 18);

        return rtrim($debut).'…';
    }
}

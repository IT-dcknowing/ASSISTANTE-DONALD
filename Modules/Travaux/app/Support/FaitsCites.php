<?php

namespace Modules\Travaux\Support;

use Illuminate\Support\Str;

/**
 * Relève dans un texte ce qui ne s'invente pas (taux, articles, dates, montants,
 * numéros) sous une forme comparable, quelle que soit la façon de l'écrire.
 */
final class FaitsCites
{
    private const MOIS = ['janvier' => 1, 'janv' => 1, 'fevrier' => 2, 'fevr' => 2, 'fev' => 2, 'mars' => 3, 'avril' => 4, 'avr' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7, 'juil' => 7, 'aout' => 8, 'septembre' => 9, 'sept' => 9, 'octobre' => 10, 'oct' => 10, 'novembre' => 11, 'nov' => 11, 'decembre' => 12, 'dec' => 12];

    /** Petits nombres souvent écrits en lettres dans les textes officiels ; « un » est d'abord un article. */
    private const EN_LETTRES = ['deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'six' => 6, 'sept' => 7, 'huit' => 8, 'neuf' => 9, 'dix' => 10, 'onze' => 11, 'douze' => 12, 'quinze' => 15, 'vingt' => 20, 'trente' => 30];

    private const NOMBRE = '\d{1,3}(?:[ .\x{00A0}\x{202F}]\d{3})+(?!\d)(?:,\d+)?|\d+(?:[.,]\d+)?';

    /**
     * @return array<string, string> clé comparable => passage tel qu'écrit
     */
    public static function dans(string $texte): array
    {
        $faits = [];
        $mois = implode('|', array_keys(self::MOIS));
        $relever = function (string $motif, callable $cles) use (&$texte, &$faits): void {
            $texte = (string) preg_replace_callback($motif, function (array $m) use ($cles, &$faits): string {
                foreach ((array) $cles($m) as $cle) {
                    $faits[$cle] = trim($m[0]);
                }

                return ' ¤ ';
            }, $texte);
        };

        $relever('/\b(\d{4})-(\d{2})-(\d{2})\b/u', fn (array $m): string => self::jour((int) $m[1], (int) $m[2], (int) $m[3]));
        $relever('#\b(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})\b#u', fn (array $m): string => self::jour((int) $m[3], (int) $m[2], (int) $m[1]));
        $relever('/\b(\d{1,2})(?:er)?\s+('.self::accentues($mois).')\b\.?(?:\s+(\d{4})\b)?/iu', fn (array $m): string => self::jour((int) ($m[3] ?? 0), self::MOIS[Str::lower(Str::ascii($m[2]))], (int) $m[1]));
        $relever('/('.self::NOMBRE.')\s*(?:%|pour\s?cents?\b)/iu', fn (array $m): string => 'taux:'.self::nombre($m[1]));
        $relever('/\bart(?:icles?|\.)\s*(\d+(?:[\s-]?(?:bis|ter|quater|nouveau))?(?:(?:\s*,\s*|\s+et\s+|\s+à\s+)\d+)*)/iu', fn (array $m): array => array_map(fn (string $n): string => 'article:'.$n, preg_match_all('/\d+/', $m[1], $n) ? $n[0] : []));
        $relever('/\bn\s?[°ºo]\s*(\d[\d-]*)/iu', fn (array $m): string => 'numero:'.ltrim(str_replace('-', '', $m[1]), '0'));
        $relever('/('.self::NOMBRE.')\s*(millions?|milliards?)\b/iu', fn (array $m): string => 'nombre:'.self::nombre((string) ((float) self::nombre($m[1]) * (str_starts_with(mb_strtolower($m[2]), 'milli') && ! str_starts_with(mb_strtolower($m[2]), 'milliard') ? 1e6 : 1e9))));
        $relever('/(?<![\pL\d])('.self::NOMBRE.')(?![\pL\d])/u', fn (array $m): string => 'nombre:'.self::nombre($m[1]));
        $relever('/\b('.implode('|', array_keys(self::EN_LETTRES)).')\b/iu', fn (array $m): string => 'nombre:'.self::EN_LETTRES[mb_strtolower($m[1])]);

        return $faits;
    }

    /**
     * Le fait se retrouve-t-il parmi ceux de la source ?
     *
     * @param  array<string, string>  $source
     */
    public static function confirme(string $cle, array $source): bool
    {
        if (isset($source[$cle])) {
            return true;
        }
        [$genre, $valeur] = explode(':', $cle, 2);

        if ($genre === 'jour') {
            [$annee, $jour] = [substr($valeur, 0, 4), substr($valeur, 5)];

            // Date sans année, d'un côté ou de l'autre : l'année doit alors figurer ailleurs dans la source.
            return $annee === '0000'
                ? array_filter(array_keys($source), fn (string $c): bool => str_starts_with($c, 'jour:') && str_ends_with($c, '-'.$jour)) !== []
                : isset($source['jour:0000-'.$jour]) && (isset($source['nombre:'.$annee]) || array_filter(array_keys($source), fn (string $c): bool => str_starts_with($c, 'jour:'.$annee)) !== []);
        }
        if ($genre === 'nombre') {
            // « 1 » se dit « un » ; une année peut n'être écrite que dans une date.
            return $valeur === '1' || (strlen($valeur) === 4 && array_filter(array_keys($source), fn (string $c): bool => str_starts_with($c, 'jour:'.$valeur)) !== []);
        }

        return $genre === 'numero' && isset($source['nombre:'.$valeur]);
    }

    public static function cleJour(string $iso): string
    {
        return 'jour:'.$iso;
    }

    private static function jour(int $annee, int $mois, int $jour): string
    {
        return sprintf('jour:%04d-%02d-%02d', $annee, $mois, $jour);
    }

    private static function nombre(string $ecrit): string
    {
        $ecrit = (string) preg_replace('/[ \x{00A0}\x{202F}]|\.(?=\d{3}(?:\D|$))/u', '', $ecrit);

        return rtrim(rtrim(number_format((float) str_replace(',', '.', $ecrit), 4, '.', ''), '0'), '.');
    }

    /**
     * Les mois s'écrivent avec ou sans accents, en majuscules ou non.
     */
    private static function accentues(string $mois): string
    {
        return strtr($mois, ['fevr' => 'f[eé]vr', 'fev' => 'f[eé]v', 'aout' => 'ao[uû]t', 'dec' => 'd[eé]c']);
    }
}

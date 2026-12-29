<?php

namespace Modules\Assistant\Support;

/**
 * Prépare pour l'écran la réflexion résumée par l'API : phrases entières, en
 * français, sans signe de mise en forme. Une phrase qui parle de la mécanique
 * interne, contient ce qui ressemble à un secret ou n'est pas en français est
 * retirée ; rien n'est jamais ajouté ni réécrit, sauf « l'utilisateur » qui
 * devient le prénom de la personne.
 *
 * Le texte rendu ne fait que s'allonger quand la réflexion s'écrit : une
 * phrase n'apparaît que terminée, donc déjà vérifiée.
 */
final class TexteReflexion
{
    /** Noms d'outils, consignes et rouages : ils n'ont rien à faire à l'écran. */
    private const MECANIQUE = '/\b\p{L}+(?:_[\p{L}\d]+)+\b(?!\.\w{2,4}\b)|[`{}\\\\]|<\/?\w+>|\$\w|https?:|www\.|\.(?:php|py|js|json|env)\b'
        .'|\b(?:outils?|tools?|prompts?|json|api|tokens?|consignes?|instructions?|identifiants?|ids?|python|scripts?|serveur|bac à sable|sandbox|conteneur|container|règles de conduite|mes règles|message système|system)\b/iu';

    private const SECRET = '/mots? de passe|password|\bcl[ée]s? (?:d.acc[èe]s|secr[èe]tes?|priv[ée]es?)|\bcode (?:secret|pin|de v[ée]rification|[àa] usage unique)|\biban\b'
        .'|\bsk-[\w-]{6,}|\b[\da-f]{8}-[\da-f]{4}-|\b(?=[a-z+\/]*\d)(?=[\d+\/]*[a-z])[a-z\d+\/]{20,}|(?<!\d)(?:\d[ .-]?){14,19}(?!\d)/iu';

    private const FRANCAIS = ['le', 'la', 'les', 'l', 'de', 'des', 'du', 'd', 'et', 'est', 'un', 'une', 'que', 'qu', 'qui', 'pour', 'dans', 'je', 'j', 'il', 'elle', 'nous', 'vous', 'sur', 'pas', 'avec', 'son', 'sa', 'ses', 'ce', 'c', 'cette', 'au', 'aux', 'mais', 'donc', 'sont', 'par', 'en', 'n', 'ne', 's', 'se', 'y', 'plus', 'sans', 'ou', 'où', 'à', 'mon', 'ma', 'mes', 'aucun', 'aucune', 'rien', 'tout', 'reste', 'voici', 'deux', 'trois', 'leur', 'leurs', 'si', 'comme', 'puis', 'ensuite', 'toujours', 'encore', 'hui', 'demain', 'hier', 'oui', 'non', 'jour'];

    private const ANGLAIS = ['the', 'and', 'of', 'to', 'is', 'are', 'was', 'were', 'in', 'for', 'with', 'that', 'this', 'it', 'i', 'user', 'should', 'need', 'needs', 'will', 'be', 'have', 'has', 'my', 'they', 'their', 'there', 'let', 'now', 'an', 'at', 'from', 'not', 'what', 'which', 'when', 'can', 'could', 'would', 'about', 'by', 'or', 'if', 'then', 'so', 'he', 'she', 'his', 'her', 'its', 'no', 'all', 'but', 'do', 'does'];

    /**
     * @param  string  $brut  Texte reçu jusqu'ici
     * @param  string  $prenom  Prénom de la personne
     * @param  bool  $fini  Faux pendant l'écriture : la phrase en cours attend d'être complète
     */
    public static function pour(string $brut, string $prenom, bool $fini = true): string
    {
        $texte = self::sansMiseEnForme($brut);
        $morceaux = preg_split('/((?<=[.!?…])[»")\]]*\h+|\h*\n\s*)/u', $texte, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        if (! $fini) {
            array_pop($morceaux);
        }

        $rendu = '';
        $enFrancais = false;
        $separateur = '';
        $garde = false;
        foreach ($morceaux as $rang => $morceau) {
            if ($rang % 2 === 1) {
                $separateur = str_contains($morceau, "\n") ? "\n" : $separateur;
                // Le guillemet ou la parenthèse qui ferme la phrase reste avec elle.
                $fermeture = trim($morceau);
                if ($fermeture !== '' && $garde) {
                    $rendu .= $fermeture;
                }

                continue;
            }

            $phrase = trim($morceau);
            $enFrancais = self::francaise($phrase, $enFrancais);
            $garde = $phrase !== '' && $enFrancais && preg_match(self::MECANIQUE, $phrase) !== 1 && preg_match(self::SECRET, $phrase) !== 1;
            if ($garde) {
                $rendu .= ($rendu === '' ? '' : ($separateur ?: ' ')).$phrase;
                $separateur = '';
            }
        }

        return self::nommer($rendu, $prenom);
    }

    private static function sansMiseEnForme(string $texte): string
    {
        // Un bloc de code n'est jamais montré, même s'il n'est pas encore refermé.
        $texte = preg_replace('/```.*?(?:```|\z)/su', "\n", $texte) ?? '';
        $texte = preg_replace('/^\h*(?:#{1,6}|>|[-*•]|\d{1,2}[.)])\h+/mu', '', $texte) ?? '';

        return preg_replace('/\*{1,3}|(?<!\p{L})_{1,2}(?=\p{L})|(?<=\p{L})_{1,2}(?!\p{L})/u', '', $texte) ?? '';
    }

    /**
     * Une phrase sans mot repère (« Total : 150 000 FCFA. ») suit la langue de celles qui la précèdent.
     */
    private static function francaise(string $phrase, bool $precedente): bool
    {
        $mots = array_count_values(preg_split('/[^\p{L}]+/u', mb_strtolower($phrase), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $total = fn (array $reperes): int => array_sum(array_intersect_key($mots, array_flip($reperes)));
        $francais = $total(self::FRANCAIS) + (preg_match('/[éèêàçùûîôœ]/iu', $phrase) === 1 ? 1 : 0);
        $anglais = $total(self::ANGLAIS);

        return $francais === $anglais ? $precedente && $francais === 0 : $francais > $anglais;
    }

    private static function nommer(string $texte, string $prenom): string
    {
        return $prenom === '' ? $texte : (preg_replace('/\bl[’\']utilisat(?:eur|rice)\b/iu', addcslashes($prenom, '\\$'), $texte) ?? $texte);
    }
}

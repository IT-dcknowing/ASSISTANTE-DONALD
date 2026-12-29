<?php

namespace Modules\Assistant\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Throwable;

/**
 * Relève le style d'un site donné en modèle : couleurs, polices, tailles,
 * arrondis et ordre des blocs. Seules des valeurs contrôlées en sortent (codes de
 * couleur, noms de police, dimensions, comptages) : aucun texte, logo ni image du
 * site, donc rien à recopier et aucune consigne cachée qui puisse atteindre Donalde.
 */
class StyleSite
{
    private const PAGE_MAX = 2_000_000;

    private const FEUILLE_MAX = 700_000;

    private const FEUILLES_MAX = 8;

    private const REGLES_MAX = 3000;

    /** Durée au-delà de laquelle l'examen s'arrête avec ce qu'il a trouvé. */
    private const SECONDES_MAX = 25;

    private const PROPRIETES = ['background-color', 'color', 'border-color', 'font-family', 'font-size', 'font-weight', 'border-radius', 'box-shadow', 'max-width', 'text-transform', 'display', 'grid-template-columns'];

    private const NOMMEES = ['white' => '#FFFFFF', 'black' => '#000000', 'red' => '#FF0000', 'blue' => '#0000FF', 'green' => '#008000', 'gray' => '#808080', 'grey' => '#808080', 'silver' => '#C0C0C0', 'navy' => '#000080', 'orange' => '#FFA500', 'gold' => '#FFD700', 'yellow' => '#FFFF00', 'purple' => '#800080', 'teal' => '#008080', 'maroon' => '#800000', 'whitesmoke' => '#F5F5F5', 'ivory' => '#FFFFF0', 'beige' => '#F5F5DC'];

    private float $fin = 0;

    /** @var array<string, string> */
    private array $variables = [];

    public function __construct(private LecteurPagePublique $lecteur) {}

    /**
     * @return array<string, mixed>
     *
     * @throws RuntimeException avec une explication lisible par l'utilisateur
     */
    public function relever(string $adresse): array
    {
        $this->fin = microtime(true) + self::SECONDES_MAX;
        $this->variables = [];

        $page = $this->lecteur->lire($adresse, ['text/html', 'application/xhtml+xml'], self::PAGE_MAX);
        $document = new DOMDocument;
        $avant = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.mb_scrub($page['contenu']), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($avant);
        $xpath = new DOMXPath($document);

        [$css, $lues, $manquees] = $this->feuilles($xpath, $page['adresse']);
        $styles = $this->appliquer($xpath, $css);
        $structure = $this->structure($xpath);

        $resultat = [
            'site' => (string) parse_url($page['adresse'], PHP_URL_HOST),
            'couleurs' => $this->couleurs($xpath, $styles, $css),
            'polices' => $this->polices($xpath, $styles, $css),
            'formes' => $this->formes($xpath, $styles),
            'blocs' => $structure,
            'feuilles_lues' => $lues,
        ];

        $reserves = array_filter([
            $structure === [] ? 'La page est construite par un programme dans le navigateur : l’ordre des blocs n’a pas pu être vu. Une capture d’écran du site jointe à la discussion compléterait le modèle.' : null,
            $manquees > 0 ? "{$manquees} feuille(s) de style n’ont pas pu être lues." : null,
            $css === '' ? 'Aucune feuille de style lisible : couleurs et polices sont incertaines.' : null,
        ]);

        return $resultat + ($reserves === [] ? [] : ['reserves' => array_values($reserves)]);
    }

    /**
     * @return array{0: string, 1: int, 2: int} Styles réunis, feuilles lues, feuilles manquées
     */
    private function feuilles(DOMXPath $xpath, string $page): array
    {
        $base = $xpath->query('//base[@href]')->item(0);
        $racine = $base instanceof DOMElement ? (LecteurPagePublique::absolue($page, $base->getAttribute('href')) ?? $page) : $page;
        $css = '';
        $lues = $manquees = 0;

        foreach ($xpath->query('//style | //link[@href]') as $noeud) {
            /** @var DOMElement $noeud */
            if ($noeud->nodeName === 'style') {
                $css .= "\n".$noeud->textContent;

                continue;
            }
            if (! in_array('stylesheet', preg_split('/\s+/', strtolower($noeud->getAttribute('rel'))) ?: [], true) || str_contains(strtolower($noeud->getAttribute('media')), 'print')) {
                continue;
            }

            $lien = LecteurPagePublique::absolue($racine, $noeud->getAttribute('href'));
            if ($lien === null || $lues + $manquees >= self::FEUILLES_MAX || $this->tempsEcoule(9)) {
                $manquees++;

                continue;
            }
            try {
                $css .= "\n".$this->lecteur->lire($lien, ['text/css'], self::FEUILLE_MAX)['contenu'];
                $lues++;
            } catch (RuntimeException) {
                $manquees++;
            }
        }

        $css = (string) preg_replace('#/\*.*?\*/#s', '', mb_scrub($css));
        preg_match_all('/(--[\w-]{1,80})\s*:\s*([^;{}]{1,200})/', $css, $trouvees, PREG_SET_ORDER);
        foreach ($trouvees as [, $nom, $valeur]) {
            // La première déclaration est celle du thème courant ; les suivantes sont surtout des thèmes sombres.
            $this->variables[$nom] ??= trim($valeur);
        }

        return [trim($css), $lues, $manquees];
    }

    /**
     * Applique les règles aux éléments de la page, dans l'ordre des feuilles.
     *
     * @return array<string, array<string, string>> Propriétés par chemin d'élément
     */
    private function appliquer(DOMXPath $xpath, string $css): array
    {
        $presentes = [];
        foreach ($xpath->query('//*[@class or @id]') as $element) {
            /** @var DOMElement $element */
            foreach (preg_split('/\s+/', $element->getAttribute('class')) ?: [] as $classe) {
                $presentes['.'.$classe] = true;
            }
            $presentes['#'.$element->getAttribute('id')] = true;
        }

        $convertisseur = new CssSelectorConverter;
        $styles = $poids = [];
        $examinees = 0;
        foreach ($this->regles($css) as $ordre => [$selecteurs, $declarations]) {
            foreach (explode(',', $selecteurs) as $selecteur) {
                $selecteur = trim($selecteur);
                if ($selecteur === '' || strlen($selecteur) > 200 || preg_match('/:(?!root)|[\[\]@%]/', $selecteur) === 1) {
                    continue;
                }
                preg_match_all('/[.#][\w-]+/u', $selecteur, $noms);
                if (array_diff($noms[0], array_keys(array_intersect_key($presentes, array_flip($noms[0])))) !== []) {
                    continue;
                }
                if (++$examinees > self::REGLES_MAX || $this->tempsEcoule(1)) {
                    break 2;
                }

                try {
                    $noeuds = $xpath->query($selecteur === ':root' ? '/html' : $convertisseur->toXPath($selecteur));
                } catch (Throwable) {
                    continue;
                }
                $force = substr_count($selecteur, '#') * 10000 + substr_count($selecteur, '.') * 100 + 1;
                foreach ($noeuds ?: [] as $i => $noeud) {
                    if ($i > 300) {
                        break;
                    }
                    $chemin = $noeud->getNodePath();
                    foreach ($declarations as $propriete => $valeur) {
                        if (($poids[$chemin][$propriete] ?? [0, 0]) <= [$force, $ordre]) {
                            $poids[$chemin][$propriete] = [$force, $ordre];
                            $styles[$chemin][$propriete] = $valeur;
                        }
                    }
                }
            }
        }

        foreach ($xpath->query('//*[@style]') as $element) {
            /** @var DOMElement $element */
            $styles[$element->getNodePath()] = $this->declarations($element->getAttribute('style')) + ($styles[$element->getNodePath()] ?? []);
        }

        return $styles;
    }

    /**
     * @return iterable<int, array{0: string, 1: array<string, string>}>
     */
    private function regles(string $css): iterable
    {
        // Les règles réservées à l'impression, au thème sombre ou aux animations faussent le relevé.
        $css = (string) preg_replace('/@(?:-webkit-)?(?:keyframes|font-face|page|property)[^{]*\{(?:[^{}]|\{[^{}]*\})*\}/i', '', $css);
        $css = (string) preg_replace('/@media[^{]*(?:print|prefers-color-scheme:\s*dark|max-width)[^{]*\{(?:[^{}]|\{[^{}]*\})*\}/i', '', $css);

        preg_match_all('/([^{};]{1,2000})\{([^{}]*)\}/', $css, $trouvees, PREG_SET_ORDER);
        foreach ($trouvees as $ordre => [, $selecteurs, $corps]) {
            $declarations = $this->declarations($corps);
            if ($declarations !== []) {
                yield $ordre => [str_replace('\\', '', $selecteurs), $declarations];
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function declarations(string $corps): array
    {
        $declarations = [];
        foreach (explode(';', $corps) as $ligne) {
            [$propriete, $valeur] = array_pad(explode(':', $ligne, 2), 2, '');
            $propriete = strtolower(trim($propriete));
            $valeur = trim(str_ireplace('!important', '', $valeur));
            if ($propriete === 'background' || $propriete === 'background-image') {
                // Un motif posé sur une couleur de fond ne la remplace pas.
                $valeur = $propriete === 'background-image' && isset($declarations['background-color']) ? '' : ($this->couleur($valeur) ?? '');
                $propriete = 'background-color';
            }
            if ($valeur !== '' && strlen($valeur) <= 300 && in_array($propriete, self::PROPRIETES, true)) {
                $declarations[$propriete] = $valeur;
            }
        }

        return $declarations;
    }

    /**
     * @param  array<string, array<string, string>>  $styles
     * @return array<string, mixed>
     */
    private function couleurs(DOMXPath $xpath, array $styles, string $css): array
    {
        $boutons = '//*[self::button or self::a or self::input][contains(@class,"btn") or contains(@class,"button") or contains(@class,"cta") or self::button or @type="submit"]';
        $theme = $xpath->query('//meta[@name="theme-color"]/@content')->item(0)?->nodeValue;

        $roles = array_filter([
            'fond' => $this->premiere($xpath, $styles, '//body | /html', 'background-color') ?? '#FFFFFF',
            'texte' => $this->premiere($xpath, $styles, '//body | /html', 'color'),
            'titres' => $this->premiere($xpath, $styles, '//h1 | //h2', 'color', true),
            'boutons_fond' => $this->premiere($xpath, $styles, $boutons, 'background-color', eviter: ['#FFFFFF', '#000000']) ?? $this->premiere($xpath, $styles, $boutons, 'background-color'),
            'boutons_texte' => $this->premiere($xpath, $styles, $boutons, 'color'),
            'liens' => $this->premiere($xpath, $styles, '//main//a | //p//a | //a', 'color'),
            'en_tete' => $this->premiere($xpath, $styles, '//header | //nav | //header/*', 'background-color'),
            'pied' => $this->premiere($xpath, $styles, '//footer | //footer/*', 'background-color'),
            'annoncee' => $theme === null ? null : $this->couleur($theme),
        ]);

        // Couleurs les plus visibles : posées sur la page d'abord, puis les plus fréquentes des feuilles.
        $comptes = [];
        foreach ($styles as $proprietes) {
            foreach (['background-color' => 3, 'color' => 1, 'border-color' => 1] as $propriete => $points) {
                $code = isset($proprietes[$propriete]) ? $this->couleur($proprietes[$propriete]) : null;
                if ($code !== null) {
                    $comptes[$code] = ($comptes[$code] ?? 0) + $points;
                }
            }
        }
        if (count($comptes) < 4) {
            preg_match_all('/#[0-9a-f]{6}\b|#[0-9a-f]{3}\b|rgb\([^)]{5,40}\)/i', $css, $trouvees);
            foreach ($trouvees[0] as $brute) {
                $code = $this->couleur($brute);
                if ($code !== null) {
                    $comptes[$code] = ($comptes[$code] ?? 0) + 0.2;
                }
            }
        }
        arsort($comptes);

        $vives = array_keys(array_filter($comptes, fn (string $code): bool => $this->saturation($code) > 0.25, ARRAY_FILTER_USE_KEY));

        return $roles + ['vives' => array_slice($vives, 0, 5), 'palette' => array_slice(array_keys($comptes), 0, 10)];
    }

    /**
     * @param  array<string, array<string, string>>  $styles
     * @return array<string, mixed>
     */
    private function polices(DOMXPath $xpath, array $styles, string $css): array
    {
        preg_match_all('/@font-face\s*\{[^}]*font-family\s*:\s*([^;}]+)/i', $css, $chargees);
        $texte = $this->premiere($xpath, $styles, '//body | /html | //p', 'font-family');

        return array_filter([
            'texte' => $this->police($texte),
            'titres' => $this->police($this->premiere($xpath, $styles, '//h1 | //h2 | //h3', 'font-family', true) ?? $texte),
            'chargees' => array_slice(array_values(array_unique(array_filter(array_map(fn (string $p): ?string => $this->police($p), $chargees[1])))), 0, 6),
            'taille_h1' => $this->dimension($this->premiere($xpath, $styles, '//h1', 'font-size')),
            'taille_h2' => $this->dimension($this->premiere($xpath, $styles, '//h2', 'font-size')),
            'taille_texte' => $this->dimension($this->premiere($xpath, $styles, '//body | //p', 'font-size')),
            'graisse_titres' => $this->dimension($this->premiere($xpath, $styles, '//h1 | //h2', 'font-weight')),
            'titres_majuscules' => $this->premiere($xpath, $styles, '//h1 | //h2', 'text-transform') === 'uppercase' ?: null,
        ]);
    }

    /**
     * @param  array<string, array<string, string>>  $styles
     * @return array<string, mixed>
     */
    private function formes(DOMXPath $xpath, array $styles): array
    {
        $cartes = '//*[contains(@class,"card") or contains(@class,"carte") or self::article]';
        $ombres = count(array_filter($styles, fn (array $s): bool => isset($s['box-shadow']) && $s['box-shadow'] !== 'none'));
        $largeurs = array_count_values(array_filter(array_map(function (array $s): ?string {
            $largeur = $this->dimension($s['max-width'] ?? null);

            return $largeur !== null && preg_match('/^(\d+)px$/', $largeur, $m) === 1 && (int) $m[1] >= 700 && (int) $m[1] <= 1920 ? $largeur : null;
        }, $styles)));
        arsort($largeurs);

        return array_filter([
            'arrondi_boutons' => $this->dimension($this->premiere($xpath, $styles, '//button | //a[contains(@class,"btn") or contains(@class,"button")]', 'border-radius')),
            'arrondi_cartes' => $this->dimension($this->premiere($xpath, $styles, $cartes, 'border-radius')),
            'ombres' => $ombres > 0 ? ($ombres > 8 ? 'marquées' : 'légères') : 'aucune',
            'largeur_contenu' => array_key_first($largeurs),
        ]);
    }

    /**
     * Ordre et composition des grands blocs, sans leur texte.
     *
     * @return list<string>
     */
    private function structure(DOMXPath $xpath): array
    {
        $blocs = [];
        foreach ($xpath->query('//header | //section | //footer | //main/div | //body/div/div[.//h2]') as $bloc) {
            /** @var DOMElement $bloc */
            if ($xpath->query('ancestor::section | ancestor::header | ancestor::footer', $bloc)->length > 0 || $xpath->query('.//section', $bloc)->length > 0 || count($blocs) >= 16) {
                continue;
            }

            $contenu = array_filter([
                $this->compte($xpath, $bloc, './/nav//a', 'lien de menu', 'liens de menu'),
                $xpath->query('.//h1', $bloc)->length > 0 ? 'grand titre' : null,
                $this->compte($xpath, $bloc, './/h2', 'titre', 'titres'),
                $this->compte($xpath, $bloc, './/h3 | .//h4', 'sous-titre', 'sous-titres'),
                $this->compte($xpath, $bloc, './/p', 'paragraphe', 'paragraphes'),
                $this->compte($xpath, $bloc, './/button | .//a[contains(@class,"btn") or contains(@class,"button") or contains(@class,"cta")]', 'bouton', 'boutons'),
                $this->compte($xpath, $bloc, './/*[contains(concat(" ",@class," "),"card") or contains(@class,"carte") or self::article]', 'carte', 'cartes'),
                $this->compte($xpath, $bloc, './/img | .//picture | .//video', 'image', 'images'),
                $this->compte($xpath, $bloc, './/table', 'tableau', 'tableaux'),
                $this->compte($xpath, $bloc, './/form', 'formulaire', 'formulaires'),
                $this->compte($xpath, $bloc, './/li', 'élément de liste', 'éléments de liste'),
            ]);
            if ($contenu !== []) {
                $blocs[] = ['header' => 'En-tête', 'footer' => 'Pied de page'][$bloc->nodeName] ?? 'Bloc';
                $blocs[array_key_last($blocs)] .= ' : '.implode(', ', $contenu);
            }
        }

        return $blocs;
    }

    private function compte(DOMXPath $xpath, DOMElement $bloc, string $chemin, string $un, string $plusieurs): ?string
    {
        $nombre = $xpath->query($chemin, $bloc)->length;

        return $nombre === 0 ? null : $nombre.' '.($nombre === 1 ? $un : $plusieurs);
    }

    /**
     * Première valeur trouvée sur ces éléments (et, au besoin, sur leurs parents).
     *
     * @param  array<string, array<string, string>>  $styles
     * @param  list<string>  $eviter
     */
    private function premiere(DOMXPath $xpath, array $styles, string $chemin, string $propriete, bool $heritee = false, array $eviter = []): ?string
    {
        $estCouleur = str_ends_with($propriete, 'color');
        foreach ($xpath->query($chemin) as $i => $noeud) {
            for ($courant = $noeud; $i < 60 && $courant instanceof DOMElement; $courant = $heritee ? $courant->parentNode : null) {
                $valeur = $styles[$courant->getNodePath()][$propriete] ?? null;
                $valeur = $valeur === null ? null : ($estCouleur ? $this->couleur($valeur) : $this->resoudre($valeur));
                if ($valeur !== null && $valeur !== '' && ! in_array($valeur, ['inherit', 'initial', 'unset', ...$eviter], true)) {
                    return $valeur;
                }
            }
        }

        return null;
    }

    private function resoudre(string $valeur, int $niveau = 0): string
    {
        return $niveau > 6 ? '' : (string) preg_replace_callback(
            '/var\(\s*(--[\w-]+)\s*(?:,\s*((?:[^()]|\([^()]*\))*))?\)/',
            fn (array $m): string => $this->resoudre($this->variables[$m[1]] ?? $m[2] ?? '', $niveau + 1),
            mb_substr($valeur, 0, 400),
        );
    }

    /**
     * Première couleur opaque d'une valeur CSS, en #RRVVBB.
     */
    private function couleur(string $valeur): ?string
    {
        $valeur = strtolower($this->resoudre($valeur));
        // Écritures sans virgules des feuilles récentes : « 15 23 42 » dans rgb(… / 1).
        if (preg_match('/#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b|(rgba?|hsla?|oklch)\(([^()]*)\)/', $valeur, $m) !== 1) {
            foreach (self::NOMMEES as $nom => $code) {
                if (preg_match('/(^|[\s,(])'.$nom.'($|[\s,)])/', $valeur) === 1) {
                    return $code;
                }
            }

            return null;
        }

        if ($m[1] !== '') {
            $hex = strlen($m[1]) <= 4 ? implode('', array_map(fn (string $c): string => $c.$c, str_split($m[1]))) : $m[1];

            return strlen($hex) === 8 && hexdec(substr($hex, 6)) < 128 ? null : '#'.strtoupper(substr($hex, 0, 6));
        }

        $parties = preg_split('/[\s,\/]+/', trim($m[3])) ?: [];
        if (count($parties) < 3 || (isset($parties[3]) && (float) $parties[3] / (str_ends_with($parties[3], '%') ? 100 : 1) < 0.5)) {
            return null;
        }
        $n = array_map(fn (string $p): float => (float) $p, $parties);
        [$r, $v, $b] = match ($m[2]) {
            'rgb', 'rgba' => array_map(fn (int $i): float => str_ends_with($parties[$i], '%') ? $n[$i] * 2.55 : $n[$i], [0, 1, 2]),
            'hsl', 'hsla' => $this->depuisTeinte($n[0], $n[1] / 100, $n[2] / 100),
            default => $this->depuisOklch(str_ends_with($parties[0], '%') ? $n[0] / 100 : $n[0], str_ends_with($parties[1], '%') ? $n[1] / 250 : $n[1], $n[2]),
        };

        return sprintf('#%02X%02X%02X', ...array_map(fn (float $c): int => (int) max(0, min(255, round($c))), [$r, $v, $b]));
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function depuisTeinte(float $t, float $s, float $l): array
    {
        $a = $s * min($l, 1 - $l);
        $f = function (int $n) use ($t, $l, $a): float {
            $k = fmod($n + $t / 30 + 12, 12);

            return 255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1)));
        };

        return [$f(0), $f(8), $f(4)];
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function depuisOklch(float $l, float $c, float $t): array
    {
        $a = $c * cos(deg2rad($t));
        $b = $c * sin(deg2rad($t));
        $x = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $y = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $z = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
        $gamma = fn (float $v): float => 255 * ($v <= 0.0031308 ? 12.92 * $v : 1.055 * $v ** (1 / 2.4) - 0.055);

        return [
            $gamma(max(0, 4.0767416621 * $x - 3.3077115913 * $y + 0.2309699292 * $z)),
            $gamma(max(0, -1.2684380046 * $x + 2.6097574011 * $y - 0.3413193965 * $z)),
            $gamma(max(0, -0.0041960863 * $x - 0.7034186147 * $y + 1.7076147010 * $z)),
        ];
    }

    private function saturation(string $code): float
    {
        [$r, $v, $b] = array_map(hexdec(...), str_split(substr($code, 1), 2));
        $max = max($r, $v, $b);

        return $max < 40 ? 0 : ($max - min($r, $v, $b)) / $max;
    }

    /**
     * Nom de police seul : lettres, chiffres, espaces et tirets, 40 caractères au plus, 4 mots au plus.
     */
    private function police(?string $valeur): ?string
    {
        $valeur = $valeur === null ? '' : $this->resoudre($valeur);
        foreach (explode(',', $valeur) as $nom) {
            $nom = trim($nom, " \t\n\r\"'");
            if (preg_match('/^[A-Za-z][A-Za-z0-9 -]{1,39}$/', $nom) === 1 && Str::wordCount($nom) <= 4 && ! str_starts_with(strtolower($nom), 'var')) {
                return $nom;
            }
        }

        return null;
    }

    private function dimension(?string $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $valeur = strtolower($this->resoudre($valeur));
        if (preg_match('/^bold$/', $valeur) === 1) {
            return '700';
        }

        // clamp(min, idéal, max) : la valeur sur grand écran est la dernière.
        return preg_match_all('/\d*\.?\d+(?:px|rem|em|%)|^\d{3}$/', $valeur, $m) > 0 ? (str_starts_with($valeur, 'clamp') ? end($m[0]) : $m[0][0]) : null;
    }

    private function tempsEcoule(int $marge): bool
    {
        return microtime(true) + $marge > $this->fin;
    }
}

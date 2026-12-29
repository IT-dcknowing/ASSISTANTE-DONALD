<?php

namespace Modules\Assistant\Services;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Modules\Assistant\Support\ArchiveXml;
use Modules\Assistant\Support\Presentation;
use Modules\Assistant\Support\TypeFichier;
use RuntimeException;
use Throwable;

/**
 * Aperçu d'un document Word, Excel, PowerPoint, CSV ou texte : une page HTML
 * simple, fabriquée ici, sans service extérieur ni programme lancé. Tout texte
 * du fichier est échappé, et la page est servie isolée (EnTetesSecurite).
 *
 * L'aperçu montre le contenu et l'essentiel de la mise en forme ; le fichier
 * téléchargé reste la référence, et la page le dit.
 */
class ApercuDocument
{
    /** Formats dont on sait fabriquer l'aperçu. */
    private const EXTENSIONS = ['docx', 'xlsx', 'xlsm', 'pptx', 'csv', 'tsv', 'txt', 'md', 'log', 'json', 'xml', 'yml', 'yaml', 'ini', 'sql', 'php', 'js', 'ts', 'css', 'py', 'kt', 'java', 'eml', 'svg', 'zip'];

    private const LIGNES_MAX = 1000;

    private const COLONNES_MAX = 60;

    private const FEUILLES_MAX = 20;

    /** Éléments Word au plus : au-delà, la page devient trop lourde pour un téléphone. */
    private const BLOCS_MAX = 3000;

    private const IMAGES_MAX = 12_000_000;

    private const TEXTE_MAX = 400_000;

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private ArchiveXml $archive;

    private int $imagesRestantes = self::IMAGES_MAX;

    /** @var array<string, string> Fichier interne par identifiant de lien (Word) */
    private array $liens = [];

    /** @var array<string, int> Niveau de titre par style (Word) */
    private array $titres = [];

    /** @var array<string, string> Format de liste par « liste:niveau » (Word) */
    private array $listes = [];

    /** @var array<string, int> */
    private array $numeros = [];

    private int $blocs = 0;

    public function __construct(private ExtraitFichier $extrait) {}

    public static function sait(string $nom): bool
    {
        return in_array(TypeFichier::extension($nom), self::EXTENSIONS, true);
    }

    /**
     * @return ?string Page HTML complète, ou null si le fichier ne se lit pas
     */
    public function page(string $chemin, string $nom): ?string
    {
        try {
            [$corps, $note, $classe] = match (TypeFichier::extension($nom)) {
                'docx' => $this->dansArchive($chemin, $this->word(...)),
                'xlsx', 'xlsm' => $this->dansArchive($chemin, $this->excel(...)),
                'pptx' => $this->diapositives($chemin, $nom),
                'svg' => $this->dessin($chemin),
                'zip' => $this->dansArchive($chemin, $this->contenuArchive(...)),
                'csv', 'tsv' => $this->csv($chemin, $nom),
                default => $this->texte($chemin, $nom),
            };
        } catch (Throwable) {
            return null;
        }

        return view('assistant::apercu.document', compact('nom', 'corps', 'note', 'classe'))->render();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $lecture
     * @return T
     */
    private function dansArchive(string $chemin, callable $lecture): mixed
    {
        $this->archive = new ArchiveXml($chemin);
        $this->imagesRestantes = self::IMAGES_MAX;
        $this->liens = $this->titres = $this->listes = $this->numeros = [];
        $this->blocs = 0;

        try {
            return $lecture();
        } finally {
            $this->archive->fermer();
        }
    }

    /**
     * @return array<string, string> Partie ou adresse par identifiant de lien
     */
    private function relations(string $partie): array
    {
        return array_map(fn (array $lien): string => $lien['cible'], $this->archive->relations($partie));
    }

    // ---------------------------------------------------------------- Texte

    /**
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function texte(string $chemin, string $nom): array
    {
        $texte = $this->extrait->lire($chemin, $nom) ?? throw new RuntimeException('Texte illisible.');
        $note = mb_strlen($texte) > self::TEXTE_MAX ? 'Seul le début du fichier est montré ici.' : null;
        $texte = mb_substr($texte, 0, self::TEXTE_MAX);

        return TypeFichier::extension($nom) === 'md'
            ? [Presentation::html($texte), $note, 'feuille']
            : ['<pre>'.e($texte).'</pre>', $note, 'texte'];
    }

    /**
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function csv(string $chemin, string $nom): array
    {
        $texte = $this->extrait->lire($chemin, $nom) ?? throw new RuntimeException('Texte illisible.');
        $premiere = strtok($texte, "\n") ?: '';
        $separateur = collect([';', "\t", ',', '|'])->sortByDesc(fn (string $s): int => substr_count($premiere, $s))->first();

        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $texte);
        rewind($flux);
        $lignes = [];
        $suite = false;
        while (($ligne = fgetcsv($flux, null, $separateur, '"', '')) !== false) {
            if (count($lignes) >= self::LIGNES_MAX) {
                $suite = true;
                break;
            }
            $lignes[] = array_map(fn (?string $v): array => ['texte' => trim((string) $v), 'nombre' => preg_match('/^-?[\d\s\x{00A0}\x{202F}]+([.,]\d+)?\s*%?$/u', trim((string) $v)) === 1], array_slice($ligne, 0, self::COLONNES_MAX));
        }
        fclose($flux);

        return [$this->tableau($lignes, entete: true), $suite ? 'Les '.Number::format(self::LIGNES_MAX, locale: 'fr').' premières lignes sont montrées ici.' : null, 'classeur'];
    }

    /**
     * Montré comme une image : ce qu'un dessin contient de programme ne tourne pas.
     *
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function dessin(string $chemin): array
    {
        return ['<img alt="" src="data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($chemin)).'">', null, 'feuille'];
    }

    /**
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function contenuArchive(): array
    {
        $fichiers = $this->archive->contenu(self::LIGNES_MAX);
        $lignes = array_map(fn (array $f): array => [['texte' => $f['nom']], ['texte' => TypeFichier::tailleAffichee($f['taille']), 'nombre' => true]], $fichiers);

        return [$this->tableau([[['texte' => 'Fichier'], ['texte' => 'Taille']], ...$lignes], entete: true), 'Contenu du dossier compressé. Téléchargez-le pour ouvrir ses fichiers.', 'classeur'];
    }

    /**
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function diapositives(string $chemin, string $nom): array
    {
        $fidele = rescue(fn (): ?string => $this->dansArchive($chemin, fn (): ?string => (new ApercuPresentation($this->archive))->corps()), report: false);
        if ($fidele !== null) {
            return [$fidele, 'Aperçu simplifié : les animations et les graphiques se voient dans le fichier téléchargé.', 'diapositives'];
        }

        $texte = $this->extrait->lire($chemin, $nom) ?? throw new RuntimeException('Présentation illisible.');
        $corps = '';
        foreach (preg_split('/^\[Diapositive (\d+)\]\n?/m', $texte, flags: PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE) as $i => $morceau) {
            $corps .= $i % 2 === 0
                ? '<section class="diapositive"><small>Diapositive '.e($morceau).'</small>'
                : collect(explode("\n", trim($morceau)))->filter()->values()->map(fn (string $l, int $n): string => $n === 0 ? '<h2>'.e($l).'</h2>' : '<p>'.e($l).'</p>')->implode('').'</section>';
        }

        return [$corps, 'Seul le texte des diapositives est montré ici : téléchargez le fichier pour voir les images et la mise en page.', 'diapositives'];
    }

    /**
     * @param  array<int, array<int, array{texte: string, nombre?: bool, style?: string, colspan?: int, rowspan?: int}|null>>  $lignes  null : case couverte par une fusion
     * @param  array<int, float>  $largeurs
     */
    private function tableau(array $lignes, bool $entete = false, array $largeurs = []): string
    {
        $colonnes = max([1, ...array_map(fn (array $l): int => $l === [] ? 0 : max(array_keys($l)) + 1, $lignes)]);
        $html = '<div class="defile"><table class="grille"><thead><tr><th></th>';
        for ($c = 0; $c < $colonnes; $c++) {
            $html .= '<th'.(isset($largeurs[$c]) ? ' style="min-width:'.min(420, (int) round($largeurs[$c] * 7.2)).'px"' : '').'>'.self::lettres($c).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($lignes as $numero => $ligne) {
            $html .= '<tr'.($entete && $numero === 0 ? ' class="entete"' : '').'><th>'.($numero + 1).'</th>';
            for ($c = 0; $c < $colonnes; $c++) {
                $case = array_key_exists($c, $ligne) ? $ligne[$c] : ['texte' => ''];
                if ($case === null) {
                    continue;
                }
                $html .= '<td'.(($case['nombre'] ?? false) ? ' class="n"' : '')
                    .(($case['style'] ?? '') !== '' ? ' style="'.e($case['style']).'"' : '')
                    .(($case['colspan'] ?? 1) > 1 ? ' colspan="'.$case['colspan'].'"' : '')
                    .(($case['rowspan'] ?? 1) > 1 ? ' rowspan="'.$case['rowspan'].'"' : '')
                    .'>'.e($case['texte']).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table></div>';
    }

    /** 0 donne A, 26 donne AA. */
    private static function lettres(int $colonne): string
    {
        $lettres = '';
        for ($n = $colonne + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $lettres = chr(65 + ($n - 1) % 26).$lettres;
        }

        return $lettres;
    }

    // ---------------------------------------------------------------- Excel

    /**
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function excel(): array
    {
        $chaines = [];
        foreach ($this->archive->xml('xl/sharedStrings.xml')?->getElementsByTagName('si') ?? [] as $si) {
            $chaines[] = self::textes($si);
        }
        $styles = $this->stylesExcel();
        $liens = $this->relations('xl/workbook.xml');

        $feuilles = [];
        foreach ($this->archive->xml('xl/workbook.xml')?->getElementsByTagName('sheet') ?? [] as $feuille) {
            $partie = $liens[$feuille->getAttributeNS(self::R, 'id')] ?? '';
            if (str_contains($partie, 'worksheets/') && in_array($feuille->getAttribute('state'), ['', 'visible'], true) && count($feuilles) < self::FEUILLES_MAX) {
                $feuilles[] = ['nom' => $feuille->getAttribute('name'), 'xml' => $this->archive->xml($partie)];
            }
        }
        if ($feuilles === []) {
            throw new RuntimeException('Classeur sans feuille lisible.');
        }

        $notes = [];
        $corps = count($feuilles) < 2 ? '' : '<nav>'.collect($feuilles)->map(fn (array $f, int $i): string => '<a href="#feuille-'.$i.'">'.e($f['nom']).'</a>')->implode('').'</nav>';
        foreach ($feuilles as $i => $feuille) {
            [$lignes, $largeurs, $coupee, $sansValeur] = $this->feuille($feuille['xml'], $chaines, $styles);
            $corps .= '<section id="feuille-'.$i.'"><h2>'.e($feuille['nom']).'</h2>'.($lignes === [] ? '<p class="vide">Feuille vide.</p>' : $this->tableau($lignes, largeurs: $largeurs)).'</section>';
            if ($coupee) {
                $notes['coupee'] = 'Les '.Number::format(self::LIGNES_MAX, locale: 'fr').' premières lignes de chaque feuille sont montrées.';
            }
            if ($sansValeur) {
                $notes['formules'] = 'Certaines formules ne sont calculées qu’à l’ouverture dans Excel : elles s’affichent telles quelles.';
            }
        }
        if ($this->archive->partie('xl/charts/chart1.xml') !== null) {
            $notes['graphiques'] = 'Les graphiques se voient dans le fichier téléchargé.';
        }

        return [$corps, implode(' ', $notes) ?: null, 'classeur'];
    }

    /**
     * @param  list<string>  $chaines
     * @param  list<array{format: string, css: string}>  $styles
     * @return array{0: array<int, array<int, array<string, mixed>|null>>, 1: array<int, float>, 2: bool, 3: bool}
     */
    private function feuille(?DOMDocument $xml, array $chaines, array $styles): array
    {
        if ($xml === null) {
            return [[], [], false, false];
        }

        $largeurs = [];
        foreach ($xml->getElementsByTagName('col') as $col) {
            for ($c = (int) $col->getAttribute('min') - 1; $c < min((int) $col->getAttribute('max'), self::COLONNES_MAX); $c++) {
                $largeurs[$c] = (float) $col->getAttribute('width');
            }
        }

        $lignes = [];
        $coupee = $sansValeur = false;
        foreach ($xml->getElementsByTagName('row') as $row) {
            $l = ((int) $row->getAttribute('r') ?: count($lignes) + 1) - 1;
            if ($l >= self::LIGNES_MAX) {
                $coupee = true;
                break;
            }
            $lignes[$l] = [];
            foreach ($row->getElementsByTagName('c') as $rang => $cellule) {
                $c = self::position($cellule->getAttribute('r'))[1] ?? $rang;
                if ($c >= self::COLONNES_MAX) {
                    break;
                }
                $style = $styles[(int) $cellule->getAttribute('s')] ?? ['format' => 'General', 'css' => ''];
                $brut = $cellule->getElementsByTagName('v')->item(0)?->textContent;
                $formule = $cellule->getElementsByTagName('f')->item(0)?->textContent;
                $type = $cellule->getAttribute('t');
                $nombre = $brut !== null && in_array($type, ['', 'n'], true) && is_numeric($brut);
                if (($brut ?? '') === '' && filled($formule)) {
                    $sansValeur = true;
                }
                $lignes[$l][$c] = [
                    'texte' => match (true) {
                        ($brut ?? '') === '' && filled($formule) => '='.$formule,
                        $type === 's' => $chaines[(int) $brut] ?? '',
                        $type === 'inlineStr' => self::textes($cellule),
                        $type === 'b' => $brut === '1' ? 'VRAI' : 'FAUX',
                        $nombre => self::nombre((float) $brut, $style['format']),
                        default => (string) $brut,
                    },
                    'nombre' => $nombre,
                    'style' => $style['css'],
                ];
            }
        }
        if ($lignes === []) {
            return [[], [], false, false];
        }

        // Les lignes vides gardent leur place : les numéros restent ceux du classeur.
        for ($l = 0, $fin = max(array_keys($lignes)); $l < $fin; $l++) {
            $lignes[$l] ??= [];
        }
        ksort($lignes);

        foreach ($xml->getElementsByTagName('mergeCell') as $fusion) {
            [$debut, $fin] = [...explode(':', $fusion->getAttribute('ref')), ''];
            [$l1, $c1] = self::position($debut) ?? [null, null];
            [$l2, $c2] = self::position($fin) ?? [null, null];
            if ($l1 === null || $l2 === null || $c2 >= self::COLONNES_MAX || ! isset($lignes[$l1])) {
                continue;
            }
            $l2 = min($l2, max(array_keys($lignes)));
            for ($l = $l1; $l <= $l2; $l++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    $lignes[$l][$c] = $l === $l1 && $c === $c1 ? ['colspan' => $c2 - $c1 + 1, 'rowspan' => $l2 - $l1 + 1] + ($lignes[$l][$c] ?? ['texte' => '']) : null;
                }
            }
        }

        return [$lignes, $largeurs, $coupee, $sansValeur];
    }

    /**
     * « B3 » donne [2, 1].
     *
     * @return array{0: int, 1: int}|null
     */
    private static function position(string $reference): ?array
    {
        if (preg_match('/^([A-Z]{1,3})(\d+)$/', $reference, $m) !== 1) {
            return null;
        }

        return [(int) $m[2] - 1, array_reduce(str_split($m[1]), fn (int $total, string $lettre): int => $total * 26 + ord($lettre) - 64, 0) - 1];
    }

    /**
     * @return list<array{format: string, css: string}>
     */
    private function stylesExcel(): array
    {
        $xml = $this->archive->xml('xl/styles.xml');
        if ($xml === null) {
            return [];
        }
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $couleur = fn (?DOMElement $e): ?string => $e !== null && preg_match('/^(?:[0-9A-F]{2})?([0-9A-F]{6})$/i', $e->getAttribute('rgb'), $m) === 1 ? '#'.$m[1] : null;
        $premier = fn (string $chemin, DOMNode $noeud): ?DOMElement => ($n = $xpath->query($chemin, $noeud)?->item(0)) instanceof DOMElement ? $n : null;

        $formats = [0 => 'General', 1 => '0', 2 => '0.00', 3 => '#,##0', 4 => '#,##0.00', 9 => '0%', 10 => '0.00%', 14 => 'dd/mm/yyyy', 15 => 'dd/mm/yyyy', 16 => 'dd/mm', 17 => 'mm/yyyy', 20 => 'hh:mm', 21 => 'hh:mm', 22 => 'dd/mm/yyyy hh:mm', 37 => '#,##0', 38 => '#,##0', 39 => '#,##0.00', 40 => '#,##0.00'];
        foreach ($xpath->query('//x:numFmts/x:numFmt') as $format) {
            $formats[(int) $format->getAttribute('numFmtId')] = $format->getAttribute('formatCode');
        }

        $polices = [];
        foreach ($xpath->query('//x:fonts/x:font') as $police) {
            $polices[] = ($premier('x:b', $police) ? 'font-weight:700;' : '').($premier('x:i', $police) ? 'font-style:italic;' : '')
                .(($c = $couleur($premier('x:color', $police))) !== null ? "color:{$c};" : '');
        }
        $fonds = [];
        foreach ($xpath->query('//x:fills/x:fill') as $fond) {
            $motif = $premier('x:patternFill[@patternType="solid"]/x:fgColor', $fond);
            $fonds[] = ($c = $couleur($motif)) !== null ? "background:{$c};" : '';
        }

        $styles = [];
        foreach ($xpath->query('//x:cellXfs/x:xf') as $xf) {
            $alignement = $premier('x:alignment', $xf)?->getAttribute('horizontal');
            $styles[] = [
                'format' => $formats[(int) $xf->getAttribute('numFmtId')] ?? 'General',
                'css' => ($polices[(int) $xf->getAttribute('fontId')] ?? '').($fonds[(int) $xf->getAttribute('fillId')] ?? '')
                    .(in_array($alignement, ['left', 'center', 'right'], true) ? "text-align:{$alignement};" : ''),
            ];
        }

        return $styles;
    }

    /**
     * Nombre tel qu'Excel l'affiche, pour les formats courants (milliers, décimales, pourcentages, dates).
     */
    private static function nombre(float $valeur, string $format): string
    {
        $format = explode(';', $format)[0];
        preg_match_all('/"([^"]*)"/', $format, $m);
        $unite = trim(implode(' ', $m[1]));
        $code = (string) preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\.|_./', '', $format);

        if (preg_match('/[dy]/i', $code) === 1 || preg_match('/h/i', $code) === 1) {
            $date = (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) floor($valeur).' days')->modify('+'.(int) round(($valeur - floor($valeur)) * 86400).' seconds');
            $modele = trim((preg_match('/[dy]/i', $code) === 1 ? (preg_match('/d/i', $code) !== 1 ? 'm/Y' : (preg_match('/y/i', $code) !== 1 ? 'd/m' : 'd/m/Y')) : '').(preg_match('/h/i', $code) === 1 ? ' H:i' : ''));

            return $date->format($modele);
        }

        $pourcent = str_contains($code, '%');
        $decimales = preg_match('/\.([0#?]+)/', $code, $d) === 1 ? min(6, strlen($d[1])) : null;
        if ($pourcent) {
            $valeur *= 100;
        }
        if ($decimales === null && in_array(trim($code), ['General', '', '@'], true)) {
            $decimales = strlen(rtrim(substr(strrchr(number_format($valeur, 6, '.', ''), '.'), 1), '0'));
        }

        return number_format($valeur, $decimales ?? 0, ',', str_contains($code, ',') ? "\u{00A0}" : '').($pourcent ? "\u{00A0}%" : '').($unite !== '' ? "\u{00A0}".$unite : '');
    }

    /** Texte des éléments « t » (texte simple ou mis en forme), sans la prononciation. */
    private static function textes(DOMElement $noeud): string
    {
        $texte = '';
        foreach ($noeud->getElementsByTagName('t') as $t) {
            if ($t->parentNode?->localName !== 'rPh') {
                $texte .= $t->textContent;
            }
        }

        return $texte;
    }

    // ---------------------------------------------------------------- Word

    /**
     * @return array{0: string, 1: ?string, 2: string}
     */
    private function word(): array
    {
        $corps = $this->archive->xml('word/document.xml')?->getElementsByTagNameNS(self::W, 'body')->item(0);
        if (! $corps instanceof DOMElement) {
            throw new RuntimeException('Document Word illisible.');
        }

        $this->liens = $this->relations('word/document.xml');
        foreach ($this->archive->xml('word/styles.xml')?->getElementsByTagNameNS(self::W, 'style') ?? [] as $style) {
            $nom = Str::lower($this->valeur($style, 'name') ?? '');
            $niveau = $this->valeur($style, 'pPr/outlineLvl');
            if (preg_match('/^(?:heading|titre) (\d)$/', $nom, $m) === 1) {
                $this->titres[$style->getAttributeNS(self::W, 'styleId')] = min(4, (int) $m[1]);
            } elseif (in_array($nom, ['title', 'titre'], true)) {
                $this->titres[$style->getAttributeNS(self::W, 'styleId')] = 1;
            } elseif ($niveau !== null && (int) $niveau < 6) {
                $this->titres[$style->getAttributeNS(self::W, 'styleId')] = min(4, (int) $niveau + 1);
            }
        }
        $this->lireListes();

        $html = $this->blocs($corps);

        return [$html, $this->blocs > self::BLOCS_MAX ? 'Seul le début du document est montré ici.' : null, 'feuille'];
    }

    private function lireListes(): void
    {
        $xml = $this->archive->xml('word/numbering.xml');
        $modeles = [];
        foreach ($xml?->getElementsByTagNameNS(self::W, 'abstractNum') ?? [] as $modele) {
            foreach ($modele->getElementsByTagNameNS(self::W, 'lvl') as $niveau) {
                $modeles[$modele->getAttributeNS(self::W, 'abstractNumId')][$niveau->getAttributeNS(self::W, 'ilvl')] = $this->valeur($niveau, 'numFmt') ?? 'bullet';
            }
        }
        foreach ($xml?->getElementsByTagNameNS(self::W, 'num') ?? [] as $liste) {
            foreach ($modeles[$this->valeur($liste, 'abstractNumId') ?? ''] ?? [] as $niveau => $format) {
                $this->listes[$liste->getAttributeNS(self::W, 'numId').':'.$niveau] = $format;
            }
        }
    }

    /** Enfant direct (ou « a/b ») dans l'espace de noms Word. */
    private function enfant(DOMElement $parent, string $chemin): ?DOMElement
    {
        foreach (explode('/', $chemin) as $nom) {
            $suivant = null;
            foreach ($parent->childNodes as $enfant) {
                if ($enfant instanceof DOMElement && $enfant->localName === $nom && $enfant->namespaceURI === self::W) {
                    $suivant = $enfant;
                    break;
                }
            }
            if ($suivant === null) {
                return null;
            }
            $parent = $suivant;
        }

        return $parent;
    }

    private function valeur(DOMElement $parent, string $chemin): ?string
    {
        $element = $this->enfant($parent, $chemin);

        return $element === null ? null : $element->getAttributeNS(self::W, 'val');
    }

    private function actif(DOMElement $parent, string $chemin): bool
    {
        $element = $this->enfant($parent, $chemin);

        return $element !== null && ! in_array($element->getAttributeNS(self::W, 'val'), ['0', 'false', 'none'], true);
    }

    private function blocs(DOMElement $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $noeud) {
            if (! $noeud instanceof DOMElement || $this->blocs > self::BLOCS_MAX) {
                continue;
            }
            $html .= match ($noeud->localName) {
                'p' => $this->paragraphe($noeud),
                'tbl' => $this->tableauWord($noeud),
                'sdt' => ($contenu = $this->enfant($noeud, 'sdtContent')) !== null ? $this->blocs($contenu) : '',
                default => '',
            };
        }

        return $html;
    }

    private function paragraphe(DOMElement $p): string
    {
        $this->blocs++;
        $contenu = $this->morceaux($p);
        $proprietes = $this->enfant($p, 'pPr');
        $style = '';
        $niveau = null;
        $puce = '';

        if ($proprietes !== null) {
            $alignement = ['center' => 'center', 'right' => 'right', 'end' => 'right', 'both' => 'justify'][$this->valeur($proprietes, 'jc') ?? ''] ?? null;
            $style .= $alignement !== null ? "text-align:{$alignement};" : '';
            $style .= self::fond($this->enfant($proprietes, 'shd'), 'padding:4px 8px;');
            $niveau = $this->titres[$this->valeur($proprietes, 'pStyle') ?? ''] ?? null;

            $liste = $this->valeur($proprietes, 'numPr/numId');
            if ($liste !== null && $liste !== '0') {
                $rang = (int) ($this->valeur($proprietes, 'numPr/ilvl') ?? 0);
                $puce = '<span class="puce">'.e($this->puce($liste, $rang)).'</span>';
                $style .= 'padding-left:'.(24 + 22 * min(6, $rang)).'px;';
            } elseif (str_contains($this->valeur($proprietes, 'pStyle') ?? '', 'List') || str_contains($this->valeur($proprietes, 'pStyle') ?? '', 'Liste')) {
                $puce = '<span class="puce">•</span>';
                $style .= 'padding-left:24px;';
            }
        }

        if (trim(strip_tags($contenu, '<img>')) === '') {
            return '<p class="saut"></p>';
        }
        $balise = $niveau === null ? 'p' : 'h'.$niveau;

        return "<{$balise}".($puce !== '' ? ' class="item"' : '').($style !== '' ? ' style="'.e($style).'"' : '').">{$puce}{$contenu}</{$balise}>";
    }

    private function puce(string $liste, int $rang): string
    {
        $format = $this->listes["{$liste}:{$rang}"] ?? 'bullet';
        if (in_array($format, ['bullet', 'none', ''], true)) {
            return ['•', '◦', '▪'][$rang % 3];
        }
        // Un niveau qui avance remet à zéro ceux du dessous.
        foreach (array_keys($this->numeros) as $cle) {
            if (str_starts_with($cle, "{$liste}:") && (int) Str::after($cle, ':') > $rang) {
                unset($this->numeros[$cle]);
            }
        }
        $numero = $this->numeros["{$liste}:{$rang}"] = ($this->numeros["{$liste}:{$rang}"] ?? 0) + 1;

        return match ($format) {
            'lowerLetter' => chr(97 + ($numero - 1) % 26).')',
            'upperLetter' => chr(65 + ($numero - 1) % 26).'.',
            default => $numero.'.',
        };
    }

    private function morceaux(DOMElement $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $noeud) {
            if (! $noeud instanceof DOMElement) {
                continue;
            }
            $html .= match ($noeud->localName) {
                'r' => $this->morceau($noeud),
                'hyperlink' => $this->lien($noeud),
                'ins', 'smartTag', 'fldSimple' => $this->morceaux($noeud),
                'sdt' => ($contenu = $this->enfant($noeud, 'sdtContent')) !== null ? $this->morceaux($contenu) : '',
                default => '',
            };
        }

        return $html;
    }

    private function lien(DOMElement $lien): string
    {
        $adresse = $this->liens[$lien->getAttributeNS(self::R, 'id')] ?? '';
        $contenu = $this->morceaux($lien);

        return preg_match('#^https?://#i', $adresse) === 1
            ? '<a href="'.e($adresse).'" target="_blank" rel="noopener noreferrer">'.$contenu.'</a>'
            : $contenu;
    }

    private function morceau(DOMElement $r): string
    {
        $html = '';
        foreach ($r->childNodes as $noeud) {
            if ($noeud instanceof DOMElement) {
                $html .= match ($noeud->localName) {
                    't' => e($noeud->textContent),
                    'tab' => ' &emsp;',
                    'br', 'cr' => $noeud->getAttributeNS(self::W, 'type') === 'page' ? '<span class="page"></span>' : '<br>',
                    'noBreakHyphen' => '-',
                    'drawing', 'pict' => $this->image($noeud),
                    default => '',
                };
            }
        }
        $proprietes = $this->enfant($r, 'rPr');
        if ($html === '' || $proprietes === null) {
            return $html;
        }

        $style = ($this->actif($proprietes, 'b') ? 'font-weight:700;' : '')
            .($this->actif($proprietes, 'i') ? 'font-style:italic;' : '')
            .($this->actif($proprietes, 'u') ? 'text-decoration:underline;' : ($this->actif($proprietes, 'strike') ? 'text-decoration:line-through;' : ''))
            .(preg_match('/^[0-9A-F]{6}$/i', $couleur = $this->valeur($proprietes, 'color') ?? '') === 1 ? "color:#{$couleur};" : '')
            .(($taille = (int) $this->valeur($proprietes, 'sz')) >= 12 && $taille <= 144 ? 'font-size:'.($taille / 2).'pt;' : '')
            .self::fond($this->enfant($proprietes, 'shd'));

        return $style === '' ? $html : '<span style="'.e($style).'">'.$html.'</span>';
    }

    private static function fond(?DOMElement $trame, string $suite = ''): string
    {
        $couleur = $trame?->getAttributeNS(self::W, 'fill') ?? '';

        return preg_match('/^[0-9A-F]{6}$/i', $couleur) === 1 ? "background:#{$couleur};{$suite}" : '';
    }

    private function image(DOMElement $dessin): string
    {
        $blip = $dessin->getElementsByTagNameNS('http://schemas.openxmlformats.org/drawingml/2006/main', 'blip')->item(0);
        if (! $blip instanceof DOMElement) {
            return '';
        }
        $partie = $this->liens[$blip->getAttributeNS(self::R, 'embed')] ?? '';
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'][TypeFichier::extension($partie)] ?? null;
        $contenu = $type === null ? null : $this->archive->partie($partie, max(1, $this->imagesRestantes));
        if ($contenu === null) {
            return '<span class="absente">Image à voir dans le fichier téléchargé</span>';
        }
        $this->imagesRestantes -= strlen($contenu);

        $taille = $dessin->getElementsByTagNameNS('http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing', 'extent')->item(0);
        $largeur = $taille instanceof DOMElement ? (int) round((int) $taille->getAttribute('cx') / 9525) : 0;

        return '<img alt="" src="data:'.$type.';base64,'.base64_encode($contenu).'"'.($largeur > 0 ? ' style="width:'.min(2000, $largeur).'px"' : '').'>';
    }

    private function tableauWord(DOMElement $tableau): string
    {
        $html = '<div class="defile"><table>';
        foreach ($tableau->childNodes as $ligne) {
            if (! $ligne instanceof DOMElement || $ligne->localName !== 'tr') {
                continue;
            }
            $html .= '<tr>';
            foreach ($ligne->childNodes as $case) {
                if (! $case instanceof DOMElement || $case->localName !== 'tc') {
                    continue;
                }
                $proprietes = $this->enfant($case, 'tcPr');
                $etendue = $proprietes === null ? 1 : min(60, (int) ($this->valeur($proprietes, 'gridSpan') ?? 1));
                // Suite d'une fusion verticale : la case reste vide, sans trait au-dessus.
                $fusion = $proprietes !== null && ($f = $this->enfant($proprietes, 'vMerge')) !== null && $f->getAttributeNS(self::W, 'val') !== 'restart';
                $style = ($proprietes === null ? '' : self::fond($this->enfant($proprietes, 'shd'))).($fusion ? 'border-top-color:transparent;' : '');
                $html .= '<td'.($etendue > 1 ? ' colspan="'.$etendue.'"' : '').($style !== '' ? ' style="'.e($style).'"' : '').'>'.$this->blocs($case).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</table></div>';
    }
}

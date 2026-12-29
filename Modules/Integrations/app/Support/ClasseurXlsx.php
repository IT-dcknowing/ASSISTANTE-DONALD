<?php

namespace Modules\Integrations\Support;

use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use RuntimeException;
use ZipArchive;

/**
 * Classeur Excel (.xlsx, .xlsm) lu et rempli sans le refaire : seules les cases
 * écrites changent dans le fichier. Formules, mise en forme, graphiques, images,
 * listes et macros restent ceux de l'original.
 *
 * @phpstan-type Case array{ref: string, valeur: string, type: 'vide'|'texte'|'nombre'|'date'|'booleen'|'erreur', formule: ?string, format: 'general'|'texte'|'date'|'pourcentage', verrouillee: bool, choix: ?list<string>, brut: string}
 */
class ClasseurXlsx
{
    private const RELATIONS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const RELATIONS_STRICT = 'http://purl.oclc.org/ooxml/officeDocument/relationships';

    private const EXCEL_2010 = 'http://schemas.microsoft.com/office/spreadsheetml/2009/9/main';

    /** Taille maximale d'une feuille et du classeur une fois décompressés (octets). */
    private const FEUILLE_MAX = 12_000_000;

    private const TOTAL_MAX = 80_000_000;

    /** Caractères du classeur montrés pour décider quoi écrire. */
    private const TEXTE_MAX = 60_000;

    /** @var list<int> Formats de date et d'heure prédéfinis d'Excel */
    private const DATES = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

    private ZipArchive $zip;

    /** @var array<string, array{chemin: string, masquee: bool}> */
    private array $feuilles = [];

    /** @var array<string, array{xml: DOMDocument, cases: array<string, DOMElement>, lignes: array<int, DOMElement>, colonnes: array<int, int>, protegee: bool, fusions: array<string, string>, choix: list<array{plage: string, valeurs: list<string>}>, matrices: list<string>, changee: bool}> */
    private array $ouvertes = [];

    /** @var list<string> */
    private array $chaines = [];

    private ?DOMDocument $styles = null;

    /** @var array<string, int> */
    private array $stylesAjoutes = [];

    /** @var array<int, array{format: 'general'|'texte'|'date'|'pourcentage', verrouillee: bool}> */
    private array $stylesLus = [];

    private bool $depuis1904 = false;

    private DOMDocument $classeur;

    private function __construct(private readonly string $chemin) {}

    public static function ouvrir(string $chemin): self
    {
        $entete = (string) @file_get_contents($chemin, false, null, 0, 8);
        if (str_starts_with($entete, "\xD0\xCF\x11\xE0")) {
            throw new RuntimeException('Ce fichier est protégé par un mot de passe, ou c’est un ancien .xls : ouvrez-le dans Excel, enregistrez-le en .xlsx sans mot de passe, puis redonnez-le.');
        }

        $classeur = new self($chemin);
        $classeur->zip = new ZipArchive;
        if ($classeur->zip->open($chemin) !== true || $classeur->zip->locateName('xl/workbook.xml') === false) {
            throw new RuntimeException('Ce fichier n’est pas un classeur Excel (.xlsx) lisible.');
        }
        $classeur->charger();

        return $classeur;
    }

    public function __destruct()
    {
        if (isset($this->zip) && $this->zip->filename !== '') {
            @$this->zip->close();
        }
    }

    /**
     * Lit toutes les feuilles : le classeur ne dépend plus du fichier.
     */
    public function toutCharger(): void
    {
        array_map($this->ouvrirFeuille(...), $this->feuilles());
    }

    /**
     * @return list<string>
     */
    public function feuilles(): array
    {
        return array_keys($this->feuilles);
    }

    /**
     * Nom exact d'une feuille, ou la seule du classeur quand rien n'est précisé.
     */
    public function feuille(?string $nom): ?string
    {
        foreach ($this->feuilles() as $feuille) {
            if (mb_strtolower(trim($feuille)) === mb_strtolower(trim((string) $nom))) {
                return $feuille;
            }
        }

        return blank($nom) && count($this->feuilles) === 1 ? $this->feuilles()[0] : null;
    }

    /**
     * Case où l'on écrit réellement : la première d'un groupe de cases fusionnées.
     */
    public function ancre(string $feuille, string $ref): string
    {
        $ref = strtoupper(str_replace('$', '', trim($ref)));
        foreach ($this->ouvrirFeuille($feuille)['fusions'] as $plage => $ancre) {
            if (self::contient($plage, $ref)) {
                return $ancre;
            }
        }

        return $ref;
    }

    /**
     * @return Case
     */
    public function lire(string $feuille, string $ref): array
    {
        $f = $this->ouvrirFeuille($feuille);
        $noeud = $f['cases'][$ref] ?? null;
        $style = $noeud !== null ? (int) $noeud->getAttribute('s') : $this->styleHerite($f, $ref);
        ['format' => $format, 'verrouillee' => $verrouillee] = $this->style($style);

        $formule = $noeud !== null ? $this->enfant($noeud, 'f') : null;
        $formuleTexte = $formule !== null ? ($formule->textContent !== '' ? '='.$formule->textContent : '=(formule partagée)') : null;
        if ($formuleTexte === null && array_filter($f['matrices'], fn (string $plage): bool => self::contient($plage, $ref)) !== []) {
            $formuleTexte = '=(formule matricielle)';
        }

        [$type, $valeur, $brut] = $noeud !== null ? $this->valeur($noeud, $format) : ['vide', '', ''];
        $choix = collect($f['choix'])->first(fn (array $c): bool => self::contient($c['plage'], $ref));

        return ['ref' => $ref, 'valeur' => $valeur, 'type' => $type, 'formule' => $formuleTexte, 'format' => $format, 'verrouillee' => $f['protegee'] && $verrouillee, 'choix' => $choix['valeurs'] ?? null, 'brut' => $brut];
    }

    /**
     * Le classeur en texte : chaque case avec son repère, ce qu'elle contient et ce
     * qu'elle accepte. Les cases vides d'une ligne utilisée y figurent.
     */
    public function enTexte(?string $seulement = null): string
    {
        $texte = '';
        foreach ($this->feuilles as $nom => ['masquee' => $masquee]) {
            if ($seulement !== null && $nom !== $seulement) {
                continue;
            }
            $f = $this->ouvrirFeuille($nom);
            $texte .= "\n=== Feuille « {$nom} »".($masquee ? ' (masquée)' : '').($f['protegee'] ? ' (protégée : seules les cases déverrouillées se remplissent)' : '')." ===\n";
            $texte .= $f['fusions'] !== [] ? 'Cases fusionnées : '.implode(', ', array_slice(array_keys($f['fusions']), 0, 200))."\n" : '';
            foreach ($f['choix'] as $choix) {
                $texte .= "Liste en {$choix['plage']} : ".implode(' / ', array_slice($choix['valeurs'], 0, 60))."\n";
            }

            foreach ($f['lignes'] as $numero => $ligne) {
                $morceaux = [];
                $vides = [];
                $vider = function () use (&$morceaux, &$vides): void {
                    if ($vides !== []) {
                        $morceaux[] = count($vides) === 1 ? $vides[0].' : vide' : $vides[0].' à '.end($vides).' : vides';
                        $vides = [];
                    }
                };
                $derniere = 0;
                foreach ($this->enfants($ligne, 'c') as $case) {
                    $ref = $case->getAttribute('r');
                    [$colonne] = self::position($ref);
                    if ($this->ancre($nom, $ref) !== $ref) {
                        continue;
                    }
                    $lue = $this->lire($nom, $ref);
                    if ($lue['type'] === 'vide' && $lue['formule'] === null) {
                        if ($vides !== [] && $colonne !== $derniere + 1) {
                            $vider();
                        }
                        $vides[] = $ref.($lue['format'] === 'general' ? '' : " ({$lue['format']})").($lue['verrouillee'] ? ' (verrouillée)' : '');
                    } else {
                        $vider();
                        $morceaux[] = $ref.' : '.($lue['formule'] !== null ? 'formule '.mb_substr($lue['formule'], 0, 120).($lue['valeur'] !== '' ? " → {$lue['valeur']}" : '') : '« '.str_replace(["\r", "\n"], ' ', mb_substr($lue['valeur'], 0, 300)).' »');
                    }
                    $derniere = $colonne;
                }
                $vider();
                if ($morceaux !== []) {
                    $texte .= implode(' | ', $morceaux)."\n";
                }
                if (mb_strlen($texte) > self::TEXTE_MAX) {
                    return $texte."[Coupé ici, à la ligne {$numero} de « {$nom} » : la suite du classeur n’est pas montrée.]\n";
                }
            }
        }

        return trim($texte);
    }

    /**
     * @param  'texte'|'nombre'|'date'|'pourcentage'|'booleen'|'vide'  $type
     * @param  string|float|bool|null  $valeur  Date en AAAA-MM-JJ ; pourcentage en fraction (0,18 pour 18 %)
     */
    public function ecrire(string $feuille, string $ref, string $type, string|float|bool|null $valeur): void
    {
        $lue = $this->lire($feuille, $ref);
        if ($lue['formule'] !== null) {
            throw new RuntimeException("La case {$ref} contient une formule : elle n’est pas remplacée.");
        }

        $case = $this->caseAEcrire($feuille, $ref);
        foreach (iterator_to_array($case->childNodes) as $enfant) {
            $case->removeChild($enfant);
        }
        $case->removeAttribute('t');

        if ($type === 'vide') {
            return;
        }
        if ($type === 'texte') {
            $case->setAttribute('t', 'inlineStr');
            $is = $case->appendChild($this->element($case, 'is'));
            $t = $is->appendChild($this->element($case, 't'));
            $t->setAttribute('xml:space', 'preserve');
            $t->appendChild($case->ownerDocument->createTextNode((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $valeur)));

            return;
        }

        $style = (int) $case->getAttribute('s');
        [$brut, $format] = match ($type) {
            'booleen' => [$valeur ? '1' : '0', null],
            'date' => [(string) $this->serie((string) $valeur), $lue['format'] === 'date' ? null : 14],
            'pourcentage' => [self::nombre((float) $valeur), $lue['format'] === 'pourcentage' ? null : 10],
            default => [self::nombre((float) $valeur), null],
        };
        if ($type === 'booleen') {
            $case->setAttribute('t', 'b');
        }
        if ($format !== null) {
            $case->setAttribute('s', (string) $this->styleAvecFormat($style, $format));
        }
        $case->appendChild($this->element($case, 'v'))->textContent = $brut;
    }

    /**
     * Enregistre dans un nouveau fichier ; l'original n'est jamais modifié.
     */
    public function enregistrer(string $destination): void
    {
        if (! copy($this->chemin, $destination)) {
            throw new RuntimeException('Le fichier rempli n’a pas pu être enregistré.');
        }

        $parties = [];
        foreach (array_keys($this->feuilles) as $nom) {
            $ouverte = isset($this->ouvertes[$nom]);
            $f = $this->ouvrirFeuille($nom);
            // Les résultats gardés en mémoire par les formules ne valent plus : ils se recalculent à l'ouverture.
            $calculs = $this->oublierResultats($f['xml']);
            if ($f['changee'] || $calculs) {
                $parties[$this->feuilles[$nom]['chemin']] = (string) $f['xml']->saveXML();
            }
            if (! $ouverte) {
                unset($this->ouvertes[$nom]);
            }
        }
        if ($this->stylesAjoutes !== [] && $this->styles !== null) {
            $parties['xl/styles.xml'] = (string) $this->styles->saveXML();
        }
        $this->recalculerALOuverture();
        $parties['xl/workbook.xml'] = (string) $this->classeur->saveXML();

        $zip = new ZipArchive;
        if ($zip->open($destination) !== true) {
            throw new RuntimeException('Le fichier rempli n’a pas pu être enregistré.');
        }
        foreach ($parties as $chemin => $contenu) {
            $zip->addFromString($chemin, $contenu);
        }
        if (! $zip->close()) {
            throw new RuntimeException('Le fichier rempli n’a pas pu être enregistré.');
        }
    }

    /**
     * Numéro de série d'une date dans ce classeur.
     */
    public function serie(string $jour): int
    {
        return (int) Carbon::parse($this->depuis1904 ? '1904-01-01' : '1899-12-30', 'UTC')->diffInDays(Carbon::parse($jour, 'UTC'));
    }

    /**
     * @return array{0: int, 1: int} colonne et ligne, à partir de 1
     */
    public static function position(string $ref): array
    {
        if (preg_match('/^([A-Z]{1,3})([1-9]\d{0,6})$/', $ref, $m) !== 1) {
            throw new RuntimeException("Case inconnue : {$ref}.");
        }
        $colonne = 0;
        foreach (str_split($m[1]) as $lettre) {
            $colonne = $colonne * 26 + ord($lettre) - 64;
        }
        if ($colonne > 16384 || (int) $m[2] > 1048576) {
            throw new RuntimeException("Case inconnue : {$ref}.");
        }

        return [$colonne, (int) $m[2]];
    }

    private static function lettres(int $colonne): string
    {
        $lettres = '';
        for (; $colonne > 0; $colonne = intdiv($colonne - 1, 26)) {
            $lettres = chr(65 + ($colonne - 1) % 26).$lettres;
        }

        return $lettres;
    }

    /**
     * @param  string  $plages  « A1:B4 C7 »
     */
    private static function contient(string $plages, string $ref): bool
    {
        [$colonne, $ligne] = self::position($ref);
        foreach (preg_split('/\s+/', trim($plages), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $plage) {
            [$debut, $fin] = [...explode(':', str_replace('$', '', $plage)), null, null];
            $fin ??= $debut;
            // Colonnes ou lignes entières (« A:A », « 3:3 ») : bornes larges.
            $debut = ctype_alpha($debut) ? $debut.'1' : (ctype_digit($debut) ? 'A'.$debut : $debut);
            $fin = ctype_alpha($fin) ? $fin.'1048576' : (ctype_digit($fin) ? 'XFD'.$fin : $fin);
            [$c1, $l1] = self::position($debut);
            [$c2, $l2] = self::position($fin);
            if ($colonne >= $c1 && $colonne <= $c2 && $ligne >= $l1 && $ligne <= $l2) {
                return true;
            }
        }

        return false;
    }

    private static function nombre(float $valeur): string
    {
        return $valeur === floor($valeur) && abs($valeur) < 1e15 ? number_format($valeur, 0, '.', '') : rtrim(rtrim(sprintf('%.10F', $valeur), '0'), '.');
    }

    private function charger(): void
    {
        $total = 0;
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $total += (int) ($this->zip->statIndex($i)['size'] ?? 0);
        }
        if ($total > self::TOTAL_MAX) {
            throw new RuntimeException('Ce classeur est trop lourd pour être rempli ici.');
        }

        $this->classeur = $this->xml('xl/workbook.xml') ?? throw new RuntimeException('Ce classeur est abîmé.');
        $this->styles = $this->xml('xl/styles.xml');
        $this->depuis1904 = in_array($this->premier($this->classeur, 'workbookPr')?->getAttribute('date1904'), ['1', 'true'], true);

        $cibles = [];
        foreach ($this->xml('xl/_rels/workbook.xml.rels')?->getElementsByTagName('Relationship') ?? [] as $relation) {
            $cible = $relation->getAttribute('Target');
            $cibles[$relation->getAttribute('Id')] = str_starts_with($cible, '/') ? ltrim($cible, '/') : 'xl/'.$cible;
        }
        foreach ($this->tous($this->classeur, 'sheet') as $feuille) {
            $id = $feuille->getAttributeNS(self::RELATIONS, 'id') ?: $feuille->getAttributeNS(self::RELATIONS_STRICT, 'id');
            $chemin = $cibles[$id] ?? '';
            // Les feuilles de graphique n'ont pas de cases.
            if (str_contains($chemin, 'worksheets/') && $this->zip->locateName($chemin) !== false) {
                $this->feuilles[$feuille->getAttribute('name')] = ['chemin' => $chemin, 'masquee' => in_array($feuille->getAttribute('state'), ['hidden', 'veryHidden'], true)];
            }
        }
        if ($this->feuilles === []) {
            throw new RuntimeException('Ce classeur n’a aucune feuille à remplir.');
        }

        foreach ($this->tous($this->xml('xl/sharedStrings.xml'), 'si') as $chaine) {
            $this->chaines[] = $this->textes($chaine);
        }
    }

    private function xml(string $chemin): ?DOMDocument
    {
        $infos = $this->zip->statName($chemin);
        if ($infos === false) {
            return null;
        }
        if ($infos['size'] > self::FEUILLE_MAX) {
            throw new RuntimeException('Une feuille de ce classeur est trop grande pour être remplie ici.');
        }
        $contenu = (string) $this->zip->getFromName($chemin);
        $xml = new DOMDocument;
        // Un classeur n'a jamais de DOCTYPE : en présence d'un, on ne lit rien.
        if (stripos($contenu, '<!DOCTYPE') !== false || ! @$xml->loadXML($contenu, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new RuntimeException('Ce classeur est abîmé ou contient une partie illisible.');
        }

        return $xml;
    }

    /**
     * @return array{xml: DOMDocument, cases: array<string, DOMElement>, lignes: array<int, DOMElement>, colonnes: array<int, int>, protegee: bool, fusions: array<string, string>, choix: list<array{plage: string, valeurs: list<string>}>, matrices: list<string>, changee: bool}
     */
    private function ouvrirFeuille(string $nom): array
    {
        if (isset($this->ouvertes[$nom])) {
            return $this->ouvertes[$nom];
        }
        $xml = $this->xml($this->feuilles[$nom]['chemin'] ?? throw new RuntimeException("Feuille inconnue : {$nom}."));
        $f = ['xml' => $xml, 'cases' => [], 'lignes' => [], 'colonnes' => [], 'protegee' => false, 'fusions' => [], 'choix' => [], 'matrices' => [], 'changee' => false];

        $numero = 0;
        foreach ($this->tous($xml, 'row') as $ligne) {
            $numero = (int) $ligne->getAttribute('r') ?: $numero + 1;
            $ligne->setAttribute('r', (string) $numero);
            $f['lignes'][$numero] = $ligne;
            $colonne = 0;
            foreach ($this->enfants($ligne, 'c') as $case) {
                $ref = $case->getAttribute('r') ?: self::lettres($colonne + 1).$numero;
                $case->setAttribute('r', $ref);
                [$colonne] = self::position($ref);
                $f['cases'][$ref] = $case;
                $formule = $this->enfant($case, 'f');
                if ($formule !== null && $formule->getAttribute('t') === 'array' && $formule->getAttribute('ref') !== '') {
                    $f['matrices'][] = $formule->getAttribute('ref');
                }
            }
        }
        foreach ($this->tous($xml, 'col') as $col) {
            for ($c = (int) $col->getAttribute('min'), $fin = min((int) $col->getAttribute('max'), $c + 500); $c <= $fin; $c++) {
                $f['colonnes'][$c] = (int) $col->getAttribute('style');
            }
        }
        foreach ($this->tous($xml, 'mergeCell') as $fusion) {
            $f['fusions'][$fusion->getAttribute('ref')] = explode(':', $fusion->getAttribute('ref'))[0];
        }
        $protection = $this->premier($xml, 'sheetProtection');
        $f['protegee'] = in_array($protection?->getAttribute('sheet'), ['1', 'true'], true);
        // Posée avant de lire les listes : l'une d'elles peut désigner des cases de cette même feuille.
        $this->ouvertes[$nom] = $f;
        // Une liste prise dans une autre feuille est rangée à part par les versions récentes d'Excel.
        foreach ([...$this->tous($xml, 'dataValidation'), ...iterator_to_array($xml->getElementsByTagNameNS(self::EXCEL_2010, 'dataValidation'))] as $validation) {
            $plage = $validation->getAttribute('sqref') ?: trim((string) $this->enfant($validation, 'sqref')?->textContent);
            $valeurs = $validation->getAttribute('type') === 'list' && $plage !== '' ? $this->choix($nom, (string) $this->enfant($validation, 'formula1')?->textContent) : [];
            if ($valeurs !== []) {
                $f['choix'][] = ['plage' => $plage, 'valeurs' => $valeurs];
            }
        }

        return $this->ouvertes[$nom] = $f;
    }

    /**
     * Valeurs d'une liste déroulante : écrites dans la règle, ou lues dans la plage désignée.
     *
     * @return list<string>
     */
    private function choix(string $feuille, string $regle): array
    {
        $regle = ltrim(trim($regle), '=');
        if (preg_match('/^"(.*)"$/s', $regle, $m) === 1) {
            return array_values(array_filter(array_map(trim(...), explode(',', str_replace('""', '"', $m[1]))), filled(...)));
        }
        if (preg_match("/^(?:'?((?:''|[^'!])+)'?!)?\\$?([A-Z]{1,3})\\$?(\d+):\\$?([A-Z]{1,3})\\$?(\d+)$/", $regle, $m) !== 1 || $m[2] !== $m[4] || (int) $m[5] - (int) $m[3] > 300) {
            return [];
        }
        $source = $m[1] === '' ? $feuille : $this->feuille(str_replace("''", "'", $m[1]));
        if ($source === null) {
            return [];
        }

        return array_values(array_filter(array_map(fn (int $l): string => $this->lire($source, $m[2].$l)['valeur'], range((int) $m[3], (int) $m[5])), filled(...)));
    }

    /**
     * @return array{0: 'vide'|'texte'|'nombre'|'date'|'booleen'|'erreur', 1: string, 2: string}
     */
    private function valeur(DOMElement $case, string $format): array
    {
        $type = $case->getAttribute('t');
        $brut = (string) $this->enfant($case, 'v')?->textContent;
        if ($type === 'inlineStr') {
            $brut = $this->textes($case);
        } elseif ($type === 's' && $brut !== '') {
            $brut = $this->chaines[(int) $brut] ?? '';
        }
        if ($brut === '') {
            return ['vide', '', ''];
        }

        return match (true) {
            in_array($type, ['s', 'inlineStr', 'str'], true) => ['texte', $brut, $brut],
            $type === 'b' => ['booleen', $brut === '1' ? 'VRAI' : 'FAUX', $brut],
            $type === 'e' => ['erreur', $brut, $brut],
            $type === 'd' => ['date', substr($brut, 0, 10), $brut],
            $format === 'date' && is_numeric($brut) => ['date', $this->jour((float) $brut), $brut],
            $format === 'pourcentage' && is_numeric($brut) => ['nombre', str_replace('.', ',', self::nombre(round((float) $brut * 100, 6))).' %', $brut],
            default => ['nombre', str_replace('.', ',', $brut), $brut],
        };
    }

    private function jour(float $serie): string
    {
        $jour = Carbon::parse($this->depuis1904 ? '1904-01-01' : '1899-12-30', 'UTC')->addDays((int) floor($serie));
        $minutes = (int) round(($serie - floor($serie)) * 1440);

        return $serie < 1 ? sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60) : $jour->format('d/m/Y').($minutes > 0 ? sprintf(' %02d:%02d', intdiv($minutes, 60), $minutes % 60) : '');
    }

    /**
     * @return array{format: 'general'|'texte'|'date'|'pourcentage', verrouillee: bool}
     */
    private function style(int $rang): array
    {
        if (isset($this->stylesLus[$rang])) {
            return $this->stylesLus[$rang];
        }
        $xf = $this->xf($rang);
        if ($xf === null) {
            return ['format' => 'general', 'verrouillee' => true];
        }
        $id = (int) $xf->getAttribute('numFmtId');
        $code = '';
        foreach ($this->tous($this->styles, 'numFmt') as $format) {
            if ((int) $format->getAttribute('numFmtId') === $id && $format->parentNode?->localName === 'numFmts') {
                $code = (string) preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/', '', $format->getAttribute('formatCode'));
            }
        }

        return $this->stylesLus[$rang] = [
            'format' => match (true) {
                $id === 49 || $code === '@' => 'texte',
                in_array($id, self::DATES, true) || ($code !== '' && preg_match('/[dyj]|mmm|h.*m|m.*s/i', $code) === 1 && preg_match('/general|standard/i', $code) !== 1) => 'date',
                in_array($id, [9, 10], true) || str_contains($code, '%') => 'pourcentage',
                default => 'general',
            },
            'verrouillee' => ! in_array($this->enfant($xf, 'protection')?->getAttribute('locked'), ['0', 'false'], true),
        ];
    }

    private function xf(int $rang): ?DOMElement
    {
        $xfs = $this->styles !== null ? $this->premier($this->styles, 'cellXfs') : null;

        return $xfs !== null ? ($this->enfants($xfs, 'xf')[$rang] ?? null) : null;
    }

    /**
     * Même apparence, autre format de nombre : seul ce style est ajouté au classeur.
     */
    private function styleAvecFormat(int $rang, int $format): int
    {
        if (isset($this->stylesAjoutes["{$rang}-{$format}"])) {
            return $this->stylesAjoutes["{$rang}-{$format}"];
        }
        $modele = $this->xf($rang);
        if ($modele === null) {
            return $rang;
        }
        $copie = $modele->cloneNode(true);
        $copie->setAttribute('numFmtId', (string) $format);
        $copie->setAttribute('applyNumberFormat', '1');
        $xfs = $modele->parentNode;
        $xfs->appendChild($copie);
        $total = count($this->enfants($xfs, 'xf'));
        $xfs->setAttribute('count', (string) $total);

        return $this->stylesAjoutes["{$rang}-{$format}"] = $total - 1;
    }

    /**
     * @param  array{lignes: array<int, DOMElement>, colonnes: array<int, int>}  $f
     */
    private function styleHerite(array $f, string $ref): int
    {
        [$colonne, $numero] = self::position($ref);
        $ligne = $f['lignes'][$numero] ?? null;

        return $ligne !== null && in_array($ligne->getAttribute('customFormat'), ['1', 'true'], true) ? (int) $ligne->getAttribute('s') : ($f['colonnes'][$colonne] ?? 0);
    }

    private function caseAEcrire(string $feuille, string $ref): DOMElement
    {
        $this->ouvrirFeuille($feuille);
        $f = &$this->ouvertes[$feuille];
        $f['changee'] = true;
        if (isset($f['cases'][$ref])) {
            return $f['cases'][$ref];
        }

        [$colonne, $numero] = self::position($ref);
        $donnees = $this->premier($f['xml'], 'sheetData') ?? throw new RuntimeException('Cette feuille n’a pas de cases.');
        if (! isset($f['lignes'][$numero])) {
            $ligne = $this->element($donnees, 'row');
            $ligne->setAttribute('r', (string) $numero);
            $suivante = collect($f['lignes'])->filter(fn (DOMElement $l, int $n): bool => $n > $numero)->sortKeys()->first();
            $donnees->insertBefore($ligne, $suivante);
            $f['lignes'][$numero] = $ligne;
            ksort($f['lignes']);
        }
        $ligne = $f['lignes'][$numero];
        $ligne->removeAttribute('spans');

        $case = $this->element($ligne, 'c');
        $case->setAttribute('r', $ref);
        if (($style = $this->styleHerite($f, $ref)) > 0) {
            $case->setAttribute('s', (string) $style);
        }
        $suivante = null;
        foreach ($this->enfants($ligne, 'c') as $autre) {
            if (self::position($autre->getAttribute('r'))[0] > $colonne) {
                $suivante = $autre;
                break;
            }
        }
        $ligne->insertBefore($case, $suivante);
        // L'étendue annoncée ne couvre peut-être plus la feuille : Excel la recalcule.
        if (($etendue = $this->premier($f['xml'], 'dimension')) !== null) {
            $etendue->parentNode->removeChild($etendue);
        }

        return $f['cases'][$ref] = $case;
    }

    private function oublierResultats(DOMDocument $xml): bool
    {
        $changee = false;
        foreach ($this->tous($xml, 'f') as $formule) {
            $case = $formule->parentNode;
            $resultat = $case instanceof DOMElement && $case->localName === 'c' ? $this->enfant($case, 'v') : null;
            if ($resultat !== null) {
                $case->removeChild($resultat);
                $case->removeAttribute('t');
                $changee = true;
            }
        }

        return $changee;
    }

    private function recalculerALOuverture(): void
    {
        $calcul = $this->premier($this->classeur, 'calcPr');
        if ($calcul === null) {
            $calcul = $this->element($this->classeur->documentElement, 'calcPr');
            // Place imposée par le format : juste après les noms définis, ou les feuilles.
            $avant = null;
            foreach (['definedNames', 'externalReferences', 'functionGroups', 'sheets'] as $voisin) {
                if (($avant = $this->premier($this->classeur, $voisin)) !== null) {
                    break;
                }
            }
            $this->classeur->documentElement->insertBefore($calcul, $avant?->nextSibling);
        }
        $calcul->setAttribute('fullCalcOnLoad', '1');
    }

    private function element(DOMElement $voisin, string $nom): DOMElement
    {
        return $voisin->ownerDocument->createElementNS($voisin->namespaceURI, ($voisin->prefix !== '' ? $voisin->prefix.':' : '').$nom);
    }

    /**
     * @return list<DOMElement>
     */
    private function tous(?DOMDocument $xml, string $nom): array
    {
        return $xml === null ? [] : array_values(iterator_to_array($xml->getElementsByTagNameNS($xml->documentElement->namespaceURI, $nom)));
    }

    private function premier(DOMDocument $xml, string $nom): ?DOMElement
    {
        return $xml->getElementsByTagNameNS($xml->documentElement->namespaceURI, $nom)->item(0);
    }

    /**
     * @return list<DOMElement>
     */
    private function enfants(DOMElement $parent, string $nom): array
    {
        $enfants = [];
        for ($e = $parent->firstElementChild; $e !== null; $e = $e->nextElementSibling) {
            if ($e->localName === $nom) {
                $enfants[] = $e;
            }
        }

        return $enfants;
    }

    private function enfant(DOMElement $parent, string $nom): ?DOMElement
    {
        return $this->enfants($parent, $nom)[0] ?? null;
    }

    /**
     * Texte d'une chaîne, sans les annotations phonétiques.
     */
    private function textes(DOMElement $noeud): string
    {
        $texte = '';
        foreach ($noeud->getElementsByTagNameNS($noeud->namespaceURI, 't') as $t) {
            $texte .= $t->parentNode?->localName === 'rPh' ? '' : $t->textContent;
        }

        return $texte;
    }
}

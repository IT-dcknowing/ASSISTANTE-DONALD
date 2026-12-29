<?php

namespace Modules\Assistant\Services;

use DateTimeImmutable;
use Modules\Assistant\Support\TypeFichier;
use SimpleXMLElement;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * Texte d'un fichier lu directement par l'application (texte, CSV, Word, Excel,
 * PowerPoint), sans rien exécuter de son contenu.
 */
class ExtraitFichier
{
    /** Lignes lues par feuille de calcul. */
    private const LIGNES_MAX = 2000;

    /** Taille maximale d'une partie une fois décompressée : une archive piégée ne sature pas la mémoire. */
    private const PARTIE_MAX = 60_000_000;

    private const TEXTE_MAX = 5_000_000;

    public function lire(string $chemin, string $nom): ?string
    {
        try {
            $texte = match (TypeFichier::extension($nom)) {
                'docx' => $this->archive($chemin, $this->word(...)),
                'xlsx', 'xlsm' => $this->archive($chemin, $this->excel(...)),
                'pptx' => $this->archive($chemin, $this->powerpoint(...)),
                default => $this->texte($chemin, $nom),
            };
        } catch (Throwable) {
            return null;
        }

        return $texte === null || trim($texte) === '' ? null : trim($texte);
    }

    private function texte(string $chemin, string $nom): ?string
    {
        if (! in_array(TypeFichier::famille($nom), ['texte', 'tableur'], true) && ! in_array(TypeFichier::extension($nom), ['eml'], true)) {
            return null;
        }

        $contenu = (string) file_get_contents($chemin, length: self::TEXTE_MAX);
        if (str_starts_with($contenu, "\xFF\xFE") || str_starts_with($contenu, "\xFE\xFF")) {
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'UTF-16');
        }
        if (str_contains(substr($contenu, 0, 8000), "\0")) {
            return null;
        }

        return mb_check_encoding($contenu, 'UTF-8') || strlen($contenu) === self::TEXTE_MAX
            ? mb_scrub($contenu)
            : mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
    }

    /**
     * @param  callable(ZipArchive): string  $lecture
     */
    private function archive(string $chemin, callable $lecture): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $zip = new ZipArchive;
        if ($zip->open($chemin, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            return $lecture($zip);
        } finally {
            $zip->close();
        }
    }

    private function partie(ZipArchive $zip, string $nom): ?string
    {
        $infos = $zip->statName($nom);
        if ($infos === false || $infos['size'] > self::PARTIE_MAX) {
            return null;
        }

        return $zip->getFromName($nom, self::PARTIE_MAX) ?: null;
    }

    private function word(ZipArchive $zip): string
    {
        $xml = $this->partie($zip, 'word/document.xml') ?? '';
        $xml = str_replace(['</w:tc>', '</w:tr>', '<w:tab/>'], [' | ', "\n", "\t"], $xml);
        // Un paragraphe dans une cellule ne coupe pas la ligne du tableau.
        $xml = (string) preg_replace('/<\/w:p>(?=\s*\|)/', '', $xml);
        $texte = html_entity_decode(strip_tags(str_replace(['</w:p>', '<w:br/>'], "\n", $xml)), ENT_QUOTES | ENT_XML1);

        return (string) preg_replace(['/[^\S\n]+/', '/\n\s*\n+/'], [' ', "\n"], $texte);
    }

    private function powerpoint(ZipArchive $zip): string
    {
        $lignes = [];
        for ($numero = 1; ($xml = $this->partie($zip, "ppt/slides/slide{$numero}.xml")) !== null; $numero++) {
            $texte = html_entity_decode(strip_tags(str_replace(['</a:p>', '</a:tc>'], ["\n", ' | '], $xml)), ENT_QUOTES | ENT_XML1);
            $lignes[] = "[Diapositive {$numero}]\n".trim((string) preg_replace(['/[^\S\n]+/', '/\n\s*\n+/'], [' ', "\n"], $texte));
        }

        return implode("\n\n", $lignes);
    }

    private function excel(ZipArchive $zip): string
    {
        $chaines = [];
        foreach ($this->elements($this->partie($zip, 'xl/sharedStrings.xml'), 'si') as $si) {
            $chaines[] = $this->texteRiche($si);
        }

        $dates = $this->stylesDeDate($zip);
        $morceaux = [];
        foreach ($this->feuilles($zip) as $titre => $partie) {
            $lignes = ["[Feuille « {$titre} »]"];
            $lues = 0;
            foreach ($this->elements($this->partie($zip, $partie), 'row') as $ligne) {
                if (++$lues > self::LIGNES_MAX) {
                    $lignes[] = '[Feuille coupée ici : '.self::LIGNES_MAX.' premières lignes lues.]';
                    break;
                }

                $cellules = [];
                foreach ($ligne->c as $cellule) {
                    $colonne = $this->colonne((string) $cellule['r']) ?? count($cellules);
                    $cellules[$colonne] = $this->valeur($cellule, $chaines, $dates);
                }
                if (array_filter($cellules, fn (string $v): bool => $v !== '') === []) {
                    continue;
                }

                // Les cellules vides gardent leur place, sinon les colonnes se décalent.
                $derniere = min(200, max(array_keys($cellules)));
                $lignes[] = implode(' | ', array_map(fn (int $i): string => $cellules[$i] ?? '', range(0, $derniere)));
            }
            $morceaux[] = implode("\n", $lignes);
        }

        return implode("\n\n", $morceaux);
    }

    /**
     * @return array<string, string> Fichier interne par nom de feuille, dans l'ordre du classeur
     */
    private function feuilles(ZipArchive $zip): array
    {
        $liens = [];
        foreach ($this->elements($this->partie($zip, 'xl/_rels/workbook.xml.rels'), 'Relationship') as $lien) {
            $liens[(string) $lien['Id']] = ltrim(str_replace('/xl/', '', (string) $lien['Target']), '/');
        }

        $feuilles = [];
        foreach ($this->elements($this->partie($zip, 'xl/workbook.xml'), 'sheet') as $feuille) {
            $id = (string) $feuille->attributes('r', true)['id'];
            if (isset($liens[$id]) && str_starts_with($liens[$id], 'worksheets/')) {
                $feuilles[(string) $feuille['name']] = 'xl/'.$liens[$id];
            }
        }

        return $feuilles;
    }

    /**
     * Styles de cellule qui affichent une date (Excel enregistre un nombre de jours).
     *
     * @return array<int, true>
     */
    private function stylesDeDate(ZipArchive $zip): array
    {
        $xml = $this->partie($zip, 'xl/styles.xml');
        if ($xml === null || ($styles = @simplexml_load_string($xml, options: LIBXML_NONET)) === false) {
            return [];
        }

        $formats = array_fill_keys([14, 15, 16, 17, 22], true);
        foreach ($styles->numFmts->numFmt ?? [] as $format) {
            $code = (string) preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string) $format['formatCode']);
            if (preg_match('/[dy]/i', $code) === 1) {
                $formats[(int) $format['numFmtId']] = true;
            }
        }

        $dates = [];
        $indice = 0;
        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            if (isset($formats[(int) $xf['numFmtId']])) {
                $dates[$indice] = true;
            }
            $indice++;
        }

        return $dates;
    }

    /**
     * @param  list<string>  $chaines
     * @param  array<int, true>  $dates
     */
    private function valeur(SimpleXMLElement $cellule, array $chaines, array $dates): string
    {
        $brut = (string) $cellule->v;

        $valeur = match ((string) $cellule['t']) {
            's' => $chaines[(int) $brut] ?? '',
            'inlineStr' => $this->texteRiche($cellule->is),
            'b' => $brut === '1' ? 'VRAI' : 'FAUX',
            default => $brut !== '' && is_numeric($brut) && isset($dates[(int) $cellule['s']]) && (float) $brut >= 1
                ? (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) $brut.' days')->format('d/m/Y')
                : $brut,
        };

        return trim((string) preg_replace('/\s+/u', ' ', $valeur));
    }

    private function texteRiche(SimpleXMLElement $noeud): string
    {
        $texte = (string) $noeud->t;
        foreach ($noeud->r as $morceau) {
            $texte .= (string) $morceau->t;
        }

        return $texte;
    }

    /** « AB12 » donne 27 (colonnes numérotées à partir de 0). */
    private function colonne(string $reference): ?int
    {
        if (preg_match('/^([A-Z]{1,3})\d+$/', $reference, $m) !== 1) {
            return null;
        }

        return array_reduce(str_split($m[1]), fn (int $total, string $lettre): int => $total * 26 + ord($lettre) - 64, 0) - 1;
    }

    /**
     * Éléments d'un XML lus un par un, sans charger tout le document.
     *
     * @return iterable<SimpleXMLElement>
     */
    private function elements(?string $xml, string $nom): iterable
    {
        if ($xml === null) {
            return;
        }

        $lecteur = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $trouve = $lecteur instanceof XMLReader && $lecteur->read();
        while ($trouve) {
            if ($lecteur->nodeType === XMLReader::ELEMENT && $lecteur->localName === $nom) {
                $element = simplexml_load_string($lecteur->readOuterXml(), options: LIBXML_NONET);
                if ($element !== false) {
                    yield $element;
                }
                $trouve = $lecteur->next();
            } else {
                $trouve = $lecteur->read();
            }
        }
    }
}

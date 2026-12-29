<?php

namespace Modules\Courriels\Support;

use Illuminate\Support\Carbon;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Texte d'un fichier Word, Excel ou PowerPoint récent (docx, xlsx, pptx), sans
 * exécuter ni suivre quoi que ce soit : ni macro, ni lien, ni entité externe.
 * La taille décompressée est bornée (bombe de décompression).
 */
class TexteBureautique
{
    private const OCTETS_PARTIE_MAX = 10_000_000;

    private const OCTETS_TOTAL_MAX = 30_000_000;

    private const FEUILLES_MAX = 15;

    private const LIGNES_MAX = 400;

    private const COLONNES_MAX = 40;

    private int $lus = 0;

    private function __construct(private ZipArchive $archive) {}

    /**
     * @return ?string null si le fichier n'est pas un document bureautique lisible
     */
    public static function extraire(string $chemin): ?string
    {
        $archive = new ZipArchive;
        if ($archive->open($chemin, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            $lecteur = new self($archive);
            $texte = match (true) {
                $archive->locateName('word/document.xml') !== false => $lecteur->word(),
                $archive->locateName('xl/workbook.xml') !== false => $lecteur->excel(),
                $archive->locateName('ppt/presentation.xml') !== false => $lecteur->powerpoint(),
                default => null,
            };

            return filled($texte) ? trim((string) $texte) : null;
        } catch (Throwable) {
            return null;
        } finally {
            $archive->close();
        }
    }

    private function word(): string
    {
        $texte = '';
        foreach ($this->noms('#^word/(header\d*|document|footnotes|footer\d*)\.xml$#') as $nom) {
            $texte .= $this->paragraphes($this->partie($nom), 'w')."\n";
        }

        return $texte;
    }

    private function powerpoint(): string
    {
        $texte = '';
        foreach ($this->noms('#^ppt/slides/slide\d+\.xml$#') as $rang => $nom) {
            $texte .= '[Diapositive '.($rang + 1)."]\n".$this->paragraphes($this->partie($nom), 'a')."\n";
        }

        return $texte;
    }

    private function paragraphes(string $xml, string $prefixe): string
    {
        $xml = (string) preg_replace(["#</{$prefixe}:p>\\s*</{$prefixe}:tc>#", "#</{$prefixe}:p>#", "#<{$prefixe}:(br|cr)\b[^>]*/>#", "#</{$prefixe}:tc>#", "#<{$prefixe}:tab\b[^>]*/>#"], [' | ', "\n", "\n", ' | ', ' '], $xml);
        $texte = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return trim((string) preg_replace(['/[^\S\n]+/u', '/\s*\n[\s|]*\n+/'], [' ', "\n"], $texte));
    }

    private function excel(): string
    {
        $chaines = [];
        foreach ($this->xml('xl/sharedStrings.xml')?->xpath('//*[local-name()="si"]') ?? [] as $chaine) {
            $chaines[] = $this->texteDe($chaine);
        }
        $dates = $this->stylesDeDate();
        $titres = array_map(fn (SimpleXMLElement $f): string => (string) $f['name'], $this->xml('xl/workbook.xml')?->xpath('//*[local-name()="sheet"]') ?? []);

        $texte = '';
        foreach (array_slice($this->noms('#^xl/worksheets/sheet\d+\.xml$#'), 0, self::FEUILLES_MAX) as $rang => $nom) {
            $lignes = $this->xml($nom)?->xpath('//*[local-name()="row"]') ?? [];
            $texte .= '[Feuille '.($titres[$rang] ?? $rang + 1)."]\n";
            foreach (array_slice($lignes, 0, self::LIGNES_MAX) as $ligne) {
                $valeurs = [];
                foreach (array_slice($ligne->xpath('*[local-name()="c"]') ?: [], 0, self::COLONNES_MAX) as $cellule) {
                    // Les cellules vides ne sont pas écrites dans le fichier : garder chaque valeur dans sa colonne.
                    $colonne = $this->colonne((string) $cellule['r']) ?? count($valeurs);
                    while (count($valeurs) < min($colonne, self::COLONNES_MAX)) {
                        $valeurs[] = '';
                    }
                    $valeurs[] = $this->cellule($cellule, $chaines, $dates);
                }
                if (array_filter($valeurs, filled(...)) !== []) {
                    $texte .= rtrim(implode(' | ', $valeurs), ' |')."\n";
                }
            }
            if (count($lignes) > self::LIGNES_MAX) {
                $texte .= '[Feuille coupée : '.self::LIGNES_MAX.' lignes lues sur '.count($lignes).".]\n";
            }
        }

        return $texte;
    }

    /**
     * « C12 » donne 2.
     */
    private function colonne(string $reference): ?int
    {
        if (! preg_match('/^([A-Z]{1,3})\d+$/', $reference, $m)) {
            return null;
        }

        return array_reduce(str_split($m[1]), fn (int $total, string $lettre): int => $total * 26 + ord($lettre) - 64, 0) - 1;
    }

    /**
     * @param  list<string>  $chaines
     * @param  array<int, true>  $dates
     */
    private function cellule(SimpleXMLElement $cellule, array $chaines, array $dates): string
    {
        $type = (string) $cellule['t'];
        if ($type === 'inlineStr') {
            return $this->texteDe($cellule);
        }

        $valeur = (string) (($cellule->xpath('*[local-name()="v"]') ?: [])[0] ?? '');
        if ($type === 's') {
            return $chaines[(int) $valeur] ?? '';
        }

        // Excel compte les dates en jours depuis le 30 décembre 1899.
        return in_array($type, ['', 'n'], true) && is_numeric($valeur) && isset($dates[(int) $cellule['s']]) && (float) $valeur > 0 && (float) $valeur < 100_000
            ? Carbon::create(1899, 12, 30)->addMinutes((int) round((float) $valeur * 1440))->format(fmod((float) $valeur, 1) > 0 ? 'd/m/Y H:i' : 'd/m/Y')
            : $valeur;
    }

    /**
     * Styles de cellule qui affichent une date (formats prédéfinis 14 à 22, ou personnalisés).
     *
     * @return array<int, true>
     */
    private function stylesDeDate(): array
    {
        $styles = $this->xml('xl/styles.xml');
        $personnalises = [];
        foreach ($styles?->xpath('//*[local-name()="numFmt"]') ?? [] as $format) {
            $code = (string) preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string) $format['formatCode']);
            $personnalises[(int) $format['numFmtId']] = preg_match('/[dy]/i', $code) === 1;
        }

        $dates = [];
        foreach ($styles?->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?? [] as $rang => $style) {
            $format = (int) $style['numFmtId'];
            if (($format >= 14 && $format <= 17) || $format === 22 || ($personnalises[$format] ?? false)) {
                $dates[$rang] = true;
            }
        }

        return $dates;
    }

    private function texteDe(SimpleXMLElement $element): string
    {
        return trim(implode('', array_map(strval(...), $element->xpath('.//*[local-name()="t"]') ?: [])));
    }

    /**
     * @return list<string> dans l'ordre naturel (feuille 2 avant feuille 10)
     */
    private function noms(string $motif): array
    {
        $noms = [];
        for ($i = 0; $i < min($this->archive->numFiles, 5000); $i++) {
            $nom = (string) $this->archive->getNameIndex($i);
            if (preg_match($motif, $nom)) {
                $noms[] = $nom;
            }
        }
        natsort($noms);

        return array_values($noms);
    }

    private function partie(string $nom): string
    {
        $contenu = (string) $this->archive->getFromName($nom, self::OCTETS_PARTIE_MAX + 1);
        $this->lus += strlen($contenu);

        return strlen($contenu) > self::OCTETS_PARTIE_MAX || $this->lus > self::OCTETS_TOTAL_MAX ? '' : $contenu;
    }

    private function xml(string $nom): ?SimpleXMLElement
    {
        $contenu = $this->partie($nom);
        // Un document bureautique n'a jamais de DOCTYPE : s'il y en a un, c'est un piège.
        if ($contenu === '' || stripos($contenu, '<!DOCTYPE') !== false) {
            return null;
        }

        $precedent = libxml_use_internal_errors(true);
        try {
            return simplexml_load_string($contenu, options: LIBXML_NONET | LIBXML_COMPACT) ?: null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($precedent);
        }
    }
}

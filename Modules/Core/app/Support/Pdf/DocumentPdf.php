<?php

namespace Modules\Core\Support\Pdf;

/**
 * Document PDF aux couleurs du cabinet (or, blanc, un peu de noir), fabriqué
 * ici sans bibliothèque ni service extérieur : il sort à l'identique chaque
 * fois, même la nuit et même sans la clé Claude. Pages A4, unités en points,
 * origine en haut à gauche.
 */
class DocumentPdf
{
    public const LARGEUR = 595.28;

    public const HAUTEUR = 841.89;

    public const MARGE = 48.0;

    public const OR = '#FFD700';

    public const OR_FONCE = '#F2C200';

    public const OR_PALE = '#FEF9E7';

    public const NOIR = '#000000';

    public const GRIS = '#525252';

    public const TRAIT = '#E0E0E0';

    public const ROUGE = '#B91C1C';

    private const BAS = 60.0;

    /** @var array<string, Police> */
    private array $polices = [];

    /** @var list<string> */
    private array $pages = [];

    /** Position courante, depuis le haut de la page. */
    private float $y = 0;

    public function __construct(private string $titre, private string $piedDePage)
    {
        foreach (['titre' => 'Sora-ExtraBold', 'sous-titre' => 'Sora-Bold', 'texte' => 'Jakarta-Regular', 'gras' => 'Jakarta-Bold'] as $cle => $nom) {
            $this->polices[$cle] = new Police($nom);
        }
    }

    public function couverture(string $surtitre, string $titre, string $sousTitre): void
    {
        $this->nouvellePage(false);
        $this->rectangle(0, 0, self::LARGEUR, 150, self::OR);
        $this->rectangle(0, 150, self::LARGEUR, 5, self::NOIR);
        $this->rectangle(self::MARGE, 38, 26, 26, self::NOIR, 6);
        $this->ligneDeTexte(self::MARGE + 7.4, 57, 'D', 'titre', 16, self::OR);
        $this->ligneDeTexte(self::MARGE + 36, 55, mb_strtoupper($surtitre), 'gras', 8.5, self::NOIR, 1.1);
        $this->ligneDeTexte(self::MARGE, 101, $titre, 'titre', $this->taille($titre, 'titre', 27, self::LARGEUR - 2 * self::MARGE), self::NOIR);
        $this->ligneDeTexte(self::MARGE, 124, $sousTitre, 'texte', 11, self::NOIR);
        $this->y = 184;
    }

    public function titre(string $texte): void
    {
        // Un titre ne reste jamais seul en bas de page : il lui faut la place d'un début de tableau.
        $this->assurer(120);
        $this->y += 14;
        $this->rectangle(self::MARGE, $this->y - 1, 4, 17, self::OR);
        $this->ligneDeTexte(self::MARGE + 13, $this->y + 13, $texte, 'titre', 14.5, self::NOIR);
        $this->y += 30;
    }

    public function paragraphe(string $texte, float $taille = 10, string $couleur = self::NOIR, float $retrait = 0): void
    {
        foreach (preg_split('/\n+/', trim($texte)) ?: [] as $morceau) {
            foreach ($this->couper($morceau, 'texte', $taille, self::LARGEUR - 2 * self::MARGE - $retrait) as $ligne) {
                $this->assurer($taille * 1.5);
                $this->ligneDeTexte(self::MARGE + $retrait, $this->y + $taille, $ligne, 'texte', $taille, $couleur);
                $this->y += $taille * 1.5;
            }
            $this->y += 4;
        }
    }

    /**
     * Rangée de chiffres clés.
     *
     * @param  list<array{0: string, 1: string, 2?: string}>  $chiffres  valeur, libellé, précision
     */
    public function chiffres(array $chiffres): void
    {
        $ecart = 10.0;
        $largeur = (self::LARGEUR - 2 * self::MARGE - $ecart * (count($chiffres) - 1)) / count($chiffres);
        $this->assurer(84);
        foreach ($chiffres as $i => $chiffre) {
            $x = self::MARGE + $i * ($largeur + $ecart);
            $this->rectangle($x, $this->y, $largeur, 70, self::OR_PALE, 8);
            $this->rectangle($x + 12, $this->y + 11, 20, 2.5, self::OR_FONCE);
            $this->ligneDeTexte($x + 12, $this->y + 36, $chiffre[0], 'titre', $this->taille($chiffre[0], 'titre', 19, $largeur - 20), self::NOIR);
            $this->ligneDeTexte($x + 12, $this->y + 49, $chiffre[1], 'gras', $this->taille($chiffre[1], 'gras', 8.5, $largeur - 18), self::NOIR);
            $this->ligneDeTexte($x + 12, $this->y + 60, $chiffre[2] ?? '', 'texte', $this->taille($chiffre[2] ?? '', 'texte', 7.5, $largeur - 18), self::GRIS);
        }
        $this->y += 84;
    }

    public function encadre(string $titre, string $texte): void
    {
        $lignes = [];
        foreach (preg_split('/\n+/', trim($texte)) ?: [] as $morceau) {
            array_push($lignes, ...$this->couper($morceau, 'texte', 10, self::LARGEUR - 2 * self::MARGE - 32));
        }
        // Plus haut qu'une demi-page : le fond ne servirait à rien, le texte passe en paragraphes.
        if (count($lignes) > 22) {
            $this->paragraphe($texte);

            return;
        }
        $hauteur = 38 + 15 * count($lignes);
        $this->assurer($hauteur + 8);
        $this->rectangle(self::MARGE, $this->y, self::LARGEUR - 2 * self::MARGE, $hauteur, self::OR_PALE, 8);
        $this->rectangle(self::MARGE, $this->y + 8, 4, $hauteur - 16, self::OR);
        $this->ligneDeTexte(self::MARGE + 16, $this->y + 22, $titre, 'sous-titre', 10.5, self::NOIR);
        foreach ($lignes as $i => $ligne) {
            $this->ligneDeTexte(self::MARGE + 16, $this->y + 39 + 15 * $i, $ligne, 'texte', 10, self::NOIR);
        }
        $this->y += $hauteur + 10;
    }

    /**
     * Tableau dont l'en-tête se répète à chaque page. Une cellule qui commence par « ! » passe en rouge gras, par « * » en gras.
     *
     * @param  list<array{0: string, 1: float}>  $colonnes  titre et part de la largeur (total : 1)
     * @param  list<list<string>>  $lignes
     */
    public function tableau(array $colonnes, array $lignes): void
    {
        $utile = self::LARGEUR - 2 * self::MARGE;
        $entete = function () use ($colonnes, $utile): void {
            $this->rectangle(self::MARGE, $this->y, $utile, 21, self::NOIR, 5);
            $x = self::MARGE;
            foreach ($colonnes as [$titre, $part]) {
                $this->ligneDeTexte($x + 8, $this->y + 14, $titre, 'gras', 8.5, self::OR);
                $x += $part * $utile;
            }
            $this->y += 21;
        };

        $this->assurer(60);
        $entete();
        foreach ($lignes as $n => $ligne) {
            $cellules = [];
            foreach ($colonnes as $i => [, $part]) {
                $brut = $ligne[$i] ?? '';
                [$police, $couleur] = match (true) {
                    str_starts_with($brut, '!') => ['gras', self::ROUGE],
                    str_starts_with($brut, '*') => ['gras', self::NOIR],
                    default => ['texte', self::NOIR],
                };
                $cellules[] = [$this->couper(ltrim($brut, '!*'), $police, 9, $part * $utile - 14), $police, $couleur];
            }
            $hauteur = 11 + 12.5 * max(1, ...array_map(fn (array $c): int => count($c[0]), $cellules));
            if ($this->y + $hauteur > self::HAUTEUR - self::BAS) {
                $this->nouvellePage();
                $entete();
            }
            if ($n % 2 === 1) {
                $this->rectangle(self::MARGE, $this->y, $utile, $hauteur, self::OR_PALE);
            }
            $x = self::MARGE;
            foreach ($cellules as $i => [$textes, $police, $couleur]) {
                foreach ($textes as $k => $texte) {
                    $this->ligneDeTexte($x + 8, $this->y + 14 + 12.5 * $k, $texte, $police, 9, $couleur);
                }
                $x += $colonnes[$i][1] * $utile;
            }
            $this->y += $hauteur;
            $this->rectangle(self::MARGE, $this->y - .5, $utile, .5, self::TRAIT);
        }
        $this->y += 10;
    }

    public function contenu(): string
    {
        $objets = [1 => '', 2 => ''];
        $ajouter = function (string $objet) use (&$objets): int {
            $objets[] = $objet;

            return count($objets);
        };
        $flux = fn (string $donnees, string $plus = ''): string => '<< /Length '.strlen($z = (string) gzcompress($donnees, 9))." /Filter /FlateDecode{$plus} >>\nstream\n{$z}\nendstream";

        // Les pieds de page d'abord : ils utilisent aussi des lettres à inscrire.
        $nombre = count($this->pages);
        foreach ($this->pages as $i => $page) {
            $this->pages[$i] = $page.$this->commandeTexte(self::MARGE, self::HAUTEUR - 30, $this->piedDePage, 'texte', 7.5, self::GRIS)
                .$this->commandeTexte(self::LARGEUR - self::MARGE - 24, self::HAUTEUR - 30, ($i + 1)." / {$nombre}", 'gras', 7.5, self::NOIR);
        }

        $ressources = '';
        foreach (array_values($this->polices) as $i => $police) {
            $nom = 'DCK'.chr(65 + $i).'AA+'.$police->nom;
            $fichier = $ajouter($flux($police->contenu, ' /Length1 '.strlen($police->contenu)));
            $m = $police->mesures;
            $description = $ajouter("<< /Type /FontDescriptor /FontName /{$nom} /Flags 32 /FontBBox [".implode(' ', $m['boite'])."] /ItalicAngle 0 /Ascent {$m['montee']} /Descent {$m['descente']} /CapHeight {$m['capitale']} /StemV 80 /FontFile2 {$fichier} 0 R >>");
            $famille = $ajouter("<< /Type /Font /Subtype /CIDFontType2 /BaseFont /{$nom} /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor {$description} 0 R /W [0 [".implode(' ', $police->largeurs()).']] /CIDToGIDMap /Identity >>');
            $unicode = $ajouter($flux($this->correspondance($police)));
            $ressources .= "/F{$i} ".$ajouter("<< /Type /Font /Subtype /Type0 /BaseFont /{$nom} /Encoding /Identity-H /DescendantFonts [{$famille} 0 R] /ToUnicode {$unicode} 0 R >>").' 0 R ';
        }

        $feuilles = [];
        foreach ($this->pages as $page) {
            $corps = $ajouter($flux($page));
            $feuilles[] = $ajouter('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::LARGEUR.' '.self::HAUTEUR."] /Resources << /Font << {$ressources}>> >> /Contents {$corps} 0 R >>").' 0 R';
        }
        $objets[1] = '<< /Type /Catalog /Pages 2 0 R /Lang (fr-FR) /ViewerPreferences << /DisplayDocTitle true >> >>';
        $objets[2] = '<< /Type /Pages /Kids ['.implode(' ', $feuilles).'] /Count '.count($feuilles).' >>';
        $infos = $ajouter('<< /Title <FEFF'.strtoupper(bin2hex(mb_convert_encoding($this->titre, 'UTF-16BE', 'UTF-8'))).'> /Producer (Donalde) /CreationDate (D:'.now()->format('YmdHis').'Z) >>');

        $sortie = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
        $positions = [];
        foreach ($objets as $numero => $objet) {
            $positions[] = strlen($sortie);
            $sortie .= "{$numero} 0 obj\n{$objet}\nendobj\n";
        }
        $table = strlen($sortie);
        $sortie .= 'xref'."\n0 ".(count($objets) + 1)."\n0000000000 65535 f \n".implode('', array_map(fn (int $p): string => sprintf("%010d 00000 n \n", $p), $positions));

        return $sortie.'trailer << /Size '.(count($objets) + 1)." /Root 1 0 R /Info {$infos} 0 R >>\nstartxref\n{$table}\n%%EOF\n";
    }

    private function correspondance(Police $police): string
    {
        $lignes = '';
        foreach (array_chunk($police->utilises, 100, true) as $lot) {
            $lignes .= count($lot)." beginbfchar\n";
            foreach ($lot as $dessin => $code) {
                $lignes .= sprintf("<%04X> <%s>\n", $dessin, strtoupper(bin2hex(mb_convert_encoding(mb_chr($code), 'UTF-16BE', 'UTF-8'))));
            }
            $lignes .= "endbfchar\n";
        }

        return "/CIDInit /ProcSet findresource begin 12 dict begin begincmap /CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def /CMapName /Adobe-Identity-UCS def /CMapType 2 def\n1 begincodespacerange <0000> <FFFF> endcodespacerange\n{$lignes}endcmap CMapName currentdict /CMap defineresource pop end end";
    }

    private function nouvellePage(bool $rappel = true): void
    {
        $this->pages[] = '';
        $this->y = 48;
        if ($rappel) {
            $this->rectangle(0, 0, self::LARGEUR, 6, self::OR);
            $this->ligneDeTexte(self::MARGE, 32, $this->titre, 'gras', 8, self::GRIS);
            $this->y = 54;
        }
    }

    /**
     * Change de page s'il ne reste pas cette hauteur.
     */
    private function assurer(float $hauteur): void
    {
        if ($this->pages === [] || $this->y + $hauteur > self::HAUTEUR - self::BAS) {
            $this->nouvellePage();
        }
    }

    /**
     * @return list<string>
     */
    private function couper(string $texte, string $police, float $taille, float $largeur): array
    {
        $lignes = [];
        $ligne = '';
        foreach (preg_split('/\s+/u', trim($texte)) ?: [] as $mot) {
            // Un mot plus long que la colonne (adresse, référence) se coupe.
            while ($this->polices[$police]->largeur($mot, $taille) > $largeur && mb_strlen($mot) > 1) {
                $n = mb_strlen($mot);
                while ($n > 1 && $this->polices[$police]->largeur(mb_substr($mot, 0, $n), $taille) > $largeur) {
                    $n--;
                }
                if ($ligne !== '') {
                    $lignes[] = $ligne;
                    $ligne = '';
                }
                $lignes[] = mb_substr($mot, 0, $n);
                $mot = mb_substr($mot, $n);
            }
            $essai = $ligne === '' ? $mot : "{$ligne} {$mot}";
            if ($this->polices[$police]->largeur($essai, $taille) > $largeur) {
                $lignes[] = $ligne;
                $essai = $mot;
            }
            $ligne = $essai;
        }

        return $ligne === '' && $lignes !== [] ? $lignes : [...$lignes, $ligne];
    }

    private function taille(string $texte, string $police, float $souhaitee, float $largeur): float
    {
        $prise = $this->polices[$police]->largeur($texte, $souhaitee);

        return $prise > $largeur ? $souhaitee * $largeur / $prise : $souhaitee;
    }

    private function ligneDeTexte(float $x, float $y, string $texte, string $police, float $taille, string $couleur, float $espacement = 0): void
    {
        $this->pages[count($this->pages) - 1] .= $this->commandeTexte($x, $y, $texte, $police, $taille, $couleur, $espacement);
    }

    private function commandeTexte(float $x, float $y, string $texte, string $police, float $taille, string $couleur, float $espacement = 0): string
    {
        if ($texte === '') {
            return '';
        }
        $numero = array_search($police, array_keys($this->polices), true);

        return sprintf("BT %s rg /F%d %.2F Tf %.2F Tc %.2F %.2F Td <%s> Tj ET\n", $this->couleur($couleur), $numero, $taille, $espacement, $x, self::HAUTEUR - $y, $this->polices[$police]->encoder($texte));
    }

    private function rectangle(float $x, float $y, float $largeur, float $hauteur, string $couleur, float $rayon = 0): void
    {
        $bas = self::HAUTEUR - $y - $hauteur;
        if ($rayon <= 0) {
            $trace = sprintf('%.2F %.2F %.2F %.2F re f', $x, $bas, $largeur, $hauteur);
        } else {
            $k = $rayon * .4477;
            [$d, $h] = [$x + $largeur, $bas + $hauteur];
            $trace = sprintf('%.2F %.2F m %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c f',
                $x + $rayon, $bas, $d - $rayon, $bas, $d - $k, $bas, $d, $bas + $k, $d, $bas + $rayon,
                $d, $h - $rayon, $d, $h - $k, $d - $k, $h, $d - $rayon, $h,
                $x + $rayon, $h, $x + $k, $h, $x, $h - $k, $x, $h - $rayon,
                $x, $bas + $rayon, $x, $bas + $k, $x + $k, $bas, $x + $rayon, $bas);
        }
        $this->pages[count($this->pages) - 1] .= $this->couleur($couleur)." rg {$trace}\n";
    }

    private function couleur(string $hexa): string
    {
        return implode(' ', array_map(fn (string $c): string => sprintf('%.3F', hexdec($c) / 255), str_split(ltrim($hexa, '#'), 2)));
    }
}

<?php

namespace Modules\Assistant\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Modules\Assistant\Support\ArchiveXml;
use Modules\Assistant\Support\TypeFichier;

/**
 * Diapositives d'une présentation PowerPoint, dessinées à leur place : textes,
 * images, formes simples et tableaux, avec les couleurs du thème. Tout texte du
 * fichier est échappé ; les autres valeurs écrites dans la page sont des nombres
 * ou des couleurs relues ici.
 */
class ApercuPresentation
{
    private const DIAPOSITIVES_MAX = 150;

    private const IMAGES_MAX = 20_000_000;

    private const ESPACES = [
        'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
        'p' => 'http://schemas.openxmlformats.org/presentationml/2006/main',
    ];

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const IMAGES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];

    private int $largeur = 12192000;

    private int $hauteur = 6858000;

    private int $octets = self::IMAGES_MAX;

    /** @var array<string, string> Couleur (six chiffres) par nom du thème */
    private array $theme = [];

    /** @var array<string, array{type: string, cible: string}> Relations de la partie en cours */
    private array $liens = [];

    /** @var list<DOMElement> Zones réservées du modèle, de la plus proche à la plus générale */
    private array $modele = [];

    private ?DOMXPath $maitre = null;

    /** @var array<int, DOMXPath> */
    private array $chemins = [];

    public function __construct(private ArchiveXml $archive) {}

    /**
     * @return ?string null quand la présentation ne se lit pas ainsi
     */
    public function corps(): ?string
    {
        $presentation = $this->archive->xml('ppt/presentation.xml');
        if ($presentation === null) {
            return null;
        }
        $taille = $this->un('//p:sldSz', $presentation);
        $this->largeur = max(1, (int) $taille?->getAttribute('cx') ?: $this->largeur);
        $this->hauteur = max(1, (int) $taille?->getAttribute('cy') ?: $this->hauteur);

        $liens = $this->archive->relations('ppt/presentation.xml');
        $html = '';
        $rang = 0;
        foreach ($this->tous('//p:sldIdLst/p:sldId', $presentation) as $diapo) {
            if (++$rang > self::DIAPOSITIVES_MAX) {
                break;
            }
            $html .= $this->diapositive($liens[$diapo->getAttributeNS(self::R, 'id')]['cible'] ?? '', $rang);
        }

        return $html === '' ? null : $html;
    }

    private function diapositive(string $partie, int $rang): string
    {
        $xml = $this->archive->xml($partie);
        if ($xml === null) {
            return '';
        }

        $liens = $this->archive->relations($partie);
        $partieDisposition = $this->reliee($liens, 'slideLayout');
        $disposition = $partieDisposition ? $this->archive->xml($partieDisposition) : null;
        $liensDisposition = $partieDisposition ? $this->archive->relations($partieDisposition) : [];
        $partieMaitre = $this->reliee($liensDisposition, 'slideMaster');
        $maitre = $partieMaitre ? $this->archive->xml($partieMaitre) : null;
        $liensMaitre = $partieMaitre ? $this->archive->relations($partieMaitre) : [];
        $this->maitre = $maitre ? $this->chemin($maitre) : null;
        $this->lireTheme($maitre, $this->reliee($liensMaitre, 'theme'));

        $couches = array_values(array_filter([
            $maitre ? [$maitre, $liensMaitre] : null,
            $disposition ? [$disposition, $liensDisposition] : null,
            [$xml, $liens],
        ]));

        $fond = '#FFFFFF';
        $html = '';
        $dernier = count($couches) - 1;
        $avecModele = $xml->documentElement->getAttribute('showMasterSp') !== '0' && $disposition?->documentElement->getAttribute('showMasterSp') !== '0';
        foreach ($couches as $i => [$document, $liensCouche]) {
            $this->liens = $liensCouche;
            $fond = $this->fond($document) ?? $fond;
            $arbre = $this->un('/*/p:cSld/p:spTree', $document);
            if ($arbre === null || ($i === 0 && $dernier > 0 && ! $avecModele)) {
                continue;
            }
            // Du modèle, on garde le décor ; ses zones de texte servent seulement de gabarit.
            $this->modele = $i === $dernier ? $this->gabarits($disposition, $maitre) : [];
            $html .= $this->formes($arbre, $i < $dernier, [0, 0, 1, 1]);
        }

        return '<section class="diapo" aria-label="Diapositive '.$rang.'" style="aspect-ratio:'.$this->largeur.'/'.$this->hauteur.';background:'.$fond.'">'.$html.'</section>';
    }

    // ---------------------------------------------------------------- Formes

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $repere  décalage et échelle du groupe
     */
    private function formes(DOMElement $arbre, bool $decor, array $repere): string
    {
        $html = '';
        foreach ($arbre->childNodes as $forme) {
            if (! $forme instanceof DOMElement || $this->un('./*/p:cNvPr[@hidden="1"]', $forme) !== null) {
                continue;
            }
            if ($decor && $this->un('./*/p:nvPr/p:ph', $forme) !== null) {
                continue;
            }
            $html .= match ($forme->localName) {
                'sp', 'cxnSp' => $this->forme($forme, $repere),
                'pic' => $this->image($forme, $repere),
                'graphicFrame' => $this->cadre($forme, $repere),
                'grpSp' => $this->groupe($forme, $decor, $repere),
                default => '',
            };
        }

        return $html;
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $repere
     */
    private function groupe(DOMElement $groupe, bool $decor, array $repere): string
    {
        $x = $this->un('./p:grpSpPr/a:xfrm', $groupe);
        if ($x === null) {
            return $this->formes($groupe, $decor, $repere);
        }
        [$ox, $oy] = $this->couple($x, 'a:off', 'x', 'y');
        [$l, $h] = $this->couple($x, 'a:ext', 'cx', 'cy');
        [$cx, $cy] = $this->couple($x, 'a:chOff', 'x', 'y');
        [$cl, $ch] = $this->couple($x, 'a:chExt', 'cx', 'cy');
        $ex = $cl > 0 ? $l / $cl : 1;
        $ey = $ch > 0 ? $h / $ch : 1;

        return $this->formes($groupe, $decor, [
            $repere[0] + ($ox - $cx * $ex) * $repere[2], $repere[1] + ($oy - $cy * $ey) * $repere[3], $ex * $repere[2], $ey * $repere[3],
        ]);
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $repere
     */
    private function forme(DOMElement $forme, array $repere): string
    {
        $gabarits = $this->gabaritsDe($forme);
        $place = $this->place($forme, $gabarits, $repere);
        if ($place === null) {
            return '';
        }
        [$css, $largeur, $hauteur] = $place;

        $proprietes = $this->un('./p:spPr', $forme);
        $geometrie = $this->un('./a:prstGeom', $proprietes)?->getAttribute('prst') ?? '';
        $trait = $this->trait($forme, $proprietes);
        if ($forme->localName === 'cxnSp' || $geometrie === 'line') {
            return $trait === null ? '' : '<div class="f" style="'.$css.($hauteur < $largeur ? "border-top:{$trait}" : "border-left:{$trait}").'"></div>';
        }

        $fond = $this->remplissage($proprietes) ?? ($this->un('./a:noFill', $proprietes) === null ? $this->couleur($this->un('./p:style/a:fillRef[@idx!="0"]', $forme)) : null);
        foreach ($gabarits as $gabarit) {
            $fond ??= $this->remplissage($this->un('./p:spPr', $gabarit));
        }
        $css .= $fond !== null ? "background:{$fond};" : '';
        $css .= $trait !== null ? "border:{$trait};box-sizing:border-box;" : '';
        $css .= match (true) {
            $geometrie === 'ellipse' => 'border-radius:50%;',
            str_starts_with($geometrie, 'round') => 'border-radius:'.$this->cqw(min($largeur, $hauteur) * min(50000, $this->ajustement($proprietes) ?? 16667) / 100000).';',
            default => '',
        };

        $texte = $this->un('./p:txBody', $forme);
        $contenu = $texte === null ? '' : $this->texte($texte, $gabarits, $this->couleur($this->un('./p:style/a:fontRef', $forme)), $css);

        return $contenu === '' && $fond === null && $trait === null ? '' : '<div class="f" style="'.$css.'">'.$contenu.'</div>';
    }

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $repere
     */
    private function image(DOMElement $image, array $repere): string
    {
        $place = $this->place($image, $this->gabaritsDe($image), $repere);
        if ($place === null) {
            return '';
        }
        $source = $this->source($this->un('./p:blipFill/a:blip', $image));
        if ($source === null) {
            return '<div class="manque" style="'.$place[0].'">Image à voir dans le fichier téléchargé</div>';
        }

        $rogne = $this->un('./p:blipFill/a:srcRect', $image);
        [$g, $d, $h, $b] = array_map(fn (string $c): float => max(0, min(0.95, (int) $rogne?->getAttribute($c) / 100000)), ['l', 'r', 't', 'b']);
        $l = max(0.05, 1 - $g - $d);
        $v = max(0.05, 1 - $h - $b);
        $rond = $this->un('./p:spPr/a:prstGeom', $image)?->getAttribute('prst') === 'ellipse' ? 'border-radius:50%;' : '';

        return '<div class="cadre" style="'.$place[0].$rond.'"><img alt="" src="'.$source.'" style="width:'.self::n(100 / $l).'%;height:'.self::n(100 / $v).'%;left:'.self::n(-100 * $g / $l).'%;top:'.self::n(-100 * $h / $v).'%"></div>';
    }

    /**
     * Tableau, ou emplacement d'un graphique qui ne se dessine pas ici.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}  $repere
     */
    private function cadre(DOMElement $cadre, array $repere): string
    {
        $place = $this->place($cadre, [], $repere, './p:xfrm');
        if ($place === null) {
            return '';
        }
        $tableau = $this->un('.//a:tbl', $cadre);
        if ($tableau === null) {
            return '<div class="manque" style="'.$place[0].'">Graphique à voir dans le fichier téléchargé</div>';
        }

        $options = $this->un('./a:tblPr', $tableau);
        $style = $this->un('./a:tableStyleId', $options) !== null;
        $colonnes = array_map(fn (DOMElement $c): int => max(1, (int) $c->getAttribute('w')), $this->tous('./a:tblGrid/a:gridCol', $tableau));
        $total = max(1, array_sum($colonnes));
        $html = '<div class="f" style="'.$place[0].'"><table><colgroup>'.implode('', array_map(fn (int $c): string => '<col style="width:'.self::n(100 * $c / $total).'%">', $colonnes)).'</colgroup>';
        foreach ($this->tous('./a:tr', $tableau) as $i => $ligne) {
            $entete = $style && $i === 0 && $options?->getAttribute('firstRow') === '1';
            $bande = $style && ! $entete && $options?->getAttribute('bandRow') === '1' && $i % 2 === 1;
            $html .= '<tr>';
            foreach ($this->tous('./a:tc', $ligne) as $case) {
                if ($case->getAttribute('hMerge') === '1' || $case->getAttribute('vMerge') === '1') {
                    continue;
                }
                $fond = $this->remplissage($this->un('./a:tcPr', $case)) ?? ($entete ? '#'.($this->theme['accent1'] ?? '4472C4') : ($bande ? 'rgba(0,0,0,.06)' : null));
                $corps = $this->un('./a:txBody', $case);
                $css = '';
                $html .= '<td'.$this->etendue($case, 'gridSpan', 'colspan').$this->etendue($case, 'rowSpan', 'rowspan').' style="padding:.4cqw .8cqw;'.($fond ? "background:{$fond};" : '').($entete ? 'font-weight:700;' : '').'">'
                    .($corps === null ? '' : $this->texte($corps, [], $entete ? '#FFFFFF' : null, $css)).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</table></div>';
    }

    private function etendue(DOMElement $case, string $attribut, string $nom): string
    {
        $valeur = min(100, (int) $case->getAttribute($attribut));

        return $valeur > 1 ? " {$nom}=\"{$valeur}\"" : '';
    }

    // ---------------------------------------------------------------- Texte

    /**
     * @param  list<DOMElement>  $gabarits
     * @param  string  $css  Style de la forme, complété par la place du texte
     */
    private function texte(DOMElement $corps, array $gabarits, ?string $couleur, string &$css): string
    {
        $reglages = array_values(array_filter([$this->un('./a:bodyPr', $corps), ...array_map(fn (DOMElement $g): ?DOMElement => $this->un('./p:txBody/a:bodyPr', $g), $gabarits)]));
        $lire = function (string $attribut, string $defaut) use ($reglages): string {
            foreach ($reglages as $r) {
                if ($r->hasAttribute($attribut)) {
                    return $r->getAttribute($attribut);
                }
            }

            return $defaut;
        };
        $css .= 'padding:'.implode(' ', array_map(fn (array $m): string => $this->cqw((int) $lire(...$m)), [['tIns', '45720'], ['rIns', '91440'], ['bIns', '45720'], ['lIns', '91440']])).';';
        $css .= match ($lire('anchor', 't')) {
            'ctr' => 'justify-content:center;',
            'b' => 'justify-content:flex-end;',
            default => '',
        };
        $echelle = (int) $this->un('./a:bodyPr/a:normAutofit', $corps)?->getAttribute('fontScale') ?: 100000;

        $type = $gabarits === [] ? '' : $this->typeDeZone($corps->parentNode);
        $niveaux = [$this->un('./a:lstStyle', $corps), ...array_map(fn (DOMElement $g): ?DOMElement => $this->un('./p:txBody/a:lstStyle', $g), $gabarits)];
        $niveaux[] = $this->maitre === null ? null : $this->un('/p:sldMaster/p:txStyles/p:'.match (true) {
            in_array($type, ['title', 'ctrTitle'], true) => 'titleStyle',
            $type !== '' && ! in_array($type, ['dt', 'ftr', 'sldNum'], true) => 'bodyStyle',
            default => 'otherStyle',
        }, $this->maitre->document);
        $niveaux = array_values(array_filter($niveaux));

        $html = '';
        $vide = true;
        $numero = 0;
        foreach ($this->tous('./a:p', $corps) as $paragraphe) {
            $propre = $this->un('./a:pPr', $paragraphe);
            $niveau = min(8, (int) $propre?->getAttribute('lvl')) + 1;
            $styles = array_values(array_filter([$propre, ...array_map(fn (DOMElement $n): ?DOMElement => $this->un("./a:lvl{$niveau}pPr", $n), $niveaux)]));

            $morceaux = '';
            $plusGrand = 0;
            foreach ($paragraphe->childNodes as $morceau) {
                if (! $morceau instanceof DOMElement || ! in_array($morceau->localName, ['r', 'br', 'fld'], true)) {
                    continue;
                }
                if ($morceau->localName === 'br') {
                    $morceaux .= '<br>';

                    continue;
                }
                $ecrit = $this->un('./a:t', $morceau)?->textContent ?? '';
                [$style, $taille] = $this->police($this->un('./a:rPr', $morceau), $styles, $couleur, $echelle);
                $plusGrand = max($plusGrand, $taille);
                $morceaux .= '<span style="'.$style.'">'.e($ecrit).'</span>';
                $vide = $vide && trim($ecrit) === '';
            }
            [$style, $taille] = $this->police($this->un('./a:endParaRPr', $paragraphe), $styles, $couleur, $echelle);
            $taille = $plusGrand ?: $taille;

            $marge = (int) $this->attribut($styles, 'marL');
            $retrait = (int) $this->attribut($styles, 'indent');
            $avant = (int) $this->premier($styles, './a:spcBef/a:spcPts')?->getAttribute('val') / 100;
            $avant = $avant ?: $taille * (int) $this->premier($styles, './a:spcBef/a:spcPct')?->getAttribute('val') / 100000;
            $interligne = (int) $this->premier($styles, './a:lnSpc/a:spcPct')?->getAttribute('val') ?: 100000;
            $puce = '';
            if ($morceaux !== '') {
                $marque = $this->premier($styles, './a:buNone|./a:buChar|./a:buAutoNum');
                $numero = $marque?->localName === 'buAutoNum' ? $numero + 1 : 0;
                $signe = match ($marque?->localName) {
                    'buChar' => preg_match('/^[\x{2022}\x{2013}\x{2014}\x{2212}\x{2713}\x{25AA}\x{25CF}\x{25E6}\x{203A}\x{00BB}*>-]$/u', $marque->getAttribute('char')) === 1 ? $marque->getAttribute('char') : '•',
                    'buAutoNum' => $numero.'.',
                    default => null,
                };
                $puce = $signe === null ? '' : '<span style="'.$style.'font-size:'.$this->points($taille).';display:inline-block;min-width:'.$this->cqw(max(0, -$retrait)).'">'.e($signe).($retrait < 0 ? '' : ' ').'</span>';
            }

            $html .= '<p style="text-align:'.(['ctr' => 'center', 'r' => 'right', 'just' => 'justify'][$this->attribut($styles, 'algn')] ?? 'left')
                .';margin:'.$this->points($avant).' 0 0 '.$this->cqw($marge).($puce !== '' ? ';text-indent:'.$this->cqw($retrait) : '')
                .';line-height:'.self::n(1.2 * $interligne / 100000).';min-height:'.$this->points($taille).'">'.str_replace('display:inline-block;', 'display:inline-block;text-indent:0;', $puce).$morceaux.'</p>';
        }

        return $vide ? '' : $html;
    }

    /**
     * @param  list<DOMElement>  $styles  Réglages du paragraphe, du plus proche au plus général
     * @return array{0: string, 1: float} Style du morceau et taille en points
     */
    private function police(?DOMElement $propre, array $styles, ?string $couleur, int $echelle): array
    {
        $polices = array_values(array_filter([$propre, ...array_map(fn (DOMElement $s): ?DOMElement => $this->un('./a:defRPr', $s), $styles)]));
        $taille = ((int) $this->attribut($polices, 'sz') ?: 1800) / 100 * $echelle / 100000;
        $teinte = $this->remplissage($propre) ?? $couleur;
        foreach ($polices as $police) {
            $teinte ??= $this->remplissage($police);
        }
        $famille = $this->premier($polices, './a:latin')?->getAttribute('typeface') ?? '';
        $famille = preg_match('/^[\pL\pN -]{2,40}$/u', $famille) === 1 ? "font-family:'{$famille}',Calibri,Carlito,sans-serif;" : '';

        return ['font-size:'.$this->points($taille).';color:'.($teinte ?? '#'.($this->theme['tx1'] ?? '000000')).';'.$famille
            .($this->attribut($polices, 'b') === '1' ? 'font-weight:700;' : '')
            .($this->attribut($polices, 'i') === '1' ? 'font-style:italic;' : '')
            .(in_array($this->attribut($polices, 'u'), [null, '', 'none'], true) ? '' : 'text-decoration:underline;')
            .($this->attribut($polices, 'cap') === 'all' ? 'text-transform:uppercase;' : ''), $taille];
    }

    /**
     * @param  list<DOMElement>  $noeuds
     */
    private function attribut(array $noeuds, string $nom): ?string
    {
        foreach ($noeuds as $noeud) {
            if ($noeud->hasAttribute($nom)) {
                return $noeud->getAttribute($nom);
            }
        }

        return null;
    }

    /**
     * @param  list<DOMElement>  $noeuds
     */
    private function premier(array $noeuds, string $requete): ?DOMElement
    {
        foreach ($noeuds as $noeud) {
            if (($trouve = $this->un($requete, $noeud)) !== null) {
                return $trouve;
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- Modèle, places et couleurs

    /**
     * @return list<DOMElement> Zones réservées de la disposition puis du modèle
     */
    private function gabarits(?DOMDocument $disposition, ?DOMDocument $maitre): array
    {
        return array_merge(...array_map(fn (?DOMDocument $d): array => $d === null ? [] : $this->tous('/*/p:cSld/p:spTree/p:sp[p:nvSpPr/p:nvPr/p:ph]', $d), [$disposition, $maitre]));
    }

    /**
     * @return list<DOMElement>
     */
    private function gabaritsDe(DOMElement $forme): array
    {
        $zone = $this->un('./*/p:nvPr/p:ph', $forme);
        if ($zone === null) {
            return [];
        }
        $type = $zone->getAttribute('type') ?: 'body';
        $rang = $zone->getAttribute('idx');
        $familles = ['ctrTitle' => 'title', 'subTitle' => 'body', 'obj' => 'body', 'pic' => 'body', 'tbl' => 'body', 'chart' => 'body'];

        $exacts = $proches = [];
        foreach ($this->modele as $gabarit) {
            $autre = $this->un('./*/p:nvPr/p:ph', $gabarit);
            $autreType = $autre->getAttribute('type') ?: 'body';
            if ($rang !== '' && $autre->getAttribute('idx') === $rang) {
                $exacts[] = $gabarit;
            } elseif (($familles[$autreType] ?? $autreType) === ($familles[$type] ?? $type)) {
                $proches[] = $gabarit;
            }
        }

        return [...$exacts, ...$proches];
    }

    private function typeDeZone(?DOMNode $forme): string
    {
        $zone = $forme instanceof DOMElement ? $this->un('./*/p:nvPr/p:ph', $forme) : null;

        return $zone === null ? '' : ($zone->getAttribute('type') ?: 'body');
    }

    /**
     * @param  list<DOMElement>  $gabarits
     * @param  array{0: float, 1: float, 2: float, 3: float}  $repere
     * @return ?array{0: string, 1: float, 2: float} Style, largeur et hauteur
     */
    private function place(DOMElement $forme, array $gabarits, array $repere, string $requete = './p:spPr/a:xfrm'): ?array
    {
        $x = $this->premier([$forme, ...$gabarits], $requete);
        if ($x === null) {
            return null;
        }
        [$ox, $oy] = $this->couple($x, 'a:off', 'x', 'y');
        [$l, $h] = $this->couple($x, 'a:ext', 'cx', 'cy');
        $l *= $repere[2];
        $h *= $repere[3];
        $angle = (int) $x->getAttribute('rot') / 60000;
        $miroir = ($x->getAttribute('flipH') === '1' && $forme->localName === 'pic' ? 'scaleX(-1)' : '');
        $transformation = trim(($angle != 0 ? 'rotate('.self::n($angle).'deg) ' : '').$miroir);

        return ['left:'.self::n(100 * ($repere[0] + $ox * $repere[2]) / $this->largeur).'%;top:'.self::n(100 * ($repere[1] + $oy * $repere[3]) / $this->hauteur)
            .'%;width:'.self::n(100 * $l / $this->largeur).'%;height:'.self::n(100 * $h / $this->hauteur).'%;'.($transformation !== '' ? "transform:{$transformation};" : ''), $l, $h];
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function couple(DOMElement $x, string $enfant, string $a, string $b): array
    {
        $noeud = $this->un('./'.$enfant, $x);

        return [(float) $noeud?->getAttribute($a), (float) $noeud?->getAttribute($b)];
    }

    private function ajustement(?DOMElement $proprietes): ?int
    {
        $formule = $this->un('./a:prstGeom/a:avLst/a:gd', $proprietes)?->getAttribute('fmla') ?? '';

        return preg_match('/^val (\d+)$/', $formule, $m) === 1 ? (int) $m[1] : null;
    }

    private function trait(DOMElement $forme, ?DOMElement $proprietes): ?string
    {
        $ligne = $this->un('./a:ln', $proprietes);
        if ($ligne !== null && $this->un('./a:noFill', $ligne) !== null) {
            return null;
        }
        $couleur = $this->remplissage($ligne) ?? $this->couleur($this->un('./p:style/a:lnRef[@idx!="0"]', $forme));
        if ($couleur === null) {
            return null;
        }

        return 'max(1px,'.$this->cqw((int) $ligne?->getAttribute('w') ?: 9525).') '.($this->un('./a:prstDash[@val!="solid"]', $ligne) !== null ? 'dashed' : 'solid').' '.$couleur;
    }

    private function fond(DOMDocument $document): ?string
    {
        $fond = $this->un('/*/p:cSld/p:bg', $document);
        if ($fond === null) {
            return null;
        }
        $image = $this->source($this->un('./p:bgPr/a:blipFill/a:blip', $fond));

        return $image !== null ? "url({$image}) center/cover" : ($this->remplissage($this->un('./p:bgPr', $fond)) ?? $this->couleur($this->un('./p:bgRef', $fond)));
    }

    private function remplissage(?DOMElement $noeud): ?string
    {
        if ($noeud === null) {
            return null;
        }
        if (($uni = $this->un('./a:solidFill', $noeud)) !== null) {
            return $this->couleur($uni);
        }
        $etapes = array_values(array_filter(array_map(fn (DOMElement $e): ?string => ($c = $this->couleur($e)) === null ? null : $c.' '.self::n((int) $e->getAttribute('pos') / 1000).'%', $this->tous('./a:gradFill/a:gsLst/a:gs', $noeud))));

        return count($etapes) < 2 ? null : 'linear-gradient('.self::n(90 + (int) $this->un('./a:gradFill/a:lin', $noeud)?->getAttribute('ang') / 60000).'deg,'.implode(',', $etapes).')';
    }

    private function couleur(?DOMElement $noeud): ?string
    {
        $couleur = $noeud === null ? null : $this->un('./a:srgbClr|./a:schemeClr|./a:sysClr|./a:prstClr', $noeud);
        if ($couleur === null) {
            return null;
        }
        $hexa = match ($couleur->localName) {
            'srgbClr' => $couleur->getAttribute('val'),
            'schemeClr' => $this->theme[$couleur->getAttribute('val')] ?? '',
            'sysClr' => $couleur->getAttribute('lastClr'),
            default => ['black' => '000000', 'white' => 'FFFFFF', 'red' => 'FF0000', 'yellow' => 'FFFF00', 'blue' => '0000FF', 'green' => '008000', 'gray' => '808080'][$couleur->getAttribute('val')] ?? '',
        };
        if (preg_match('/^[0-9A-F]{6}$/i', $hexa) !== 1) {
            return null;
        }

        $rvb = array_map(hexdec(...), str_split($hexa, 2));
        $opacite = 1.0;
        foreach ($couleur->childNodes as $reglage) {
            $v = $reglage instanceof DOMElement ? (int) $reglage->getAttribute('val') / 100000 : 0;
            // « lumMod » suivi de « lumOff » éclaircit vers le blanc ; approché ici sur chaque composante.
            $rvb = match ($reglage->localName) {
                'lumMod', 'shade' => array_map(fn (float|int $c): float => $c * $v, $rvb),
                'lumOff' => array_map(fn (float|int $c): float => $c + 255 * $v, $rvb),
                'tint' => array_map(fn (float|int $c): float => 255 - (255 - $c) * $v, $rvb),
                default => $rvb,
            };
            $opacite = $reglage->localName === 'alpha' ? $v : $opacite;
        }
        $rvb = array_map(fn (float|int $c): int => max(0, min(255, (int) round($c))), $rvb);

        return $opacite < 1 ? 'rgba('.implode(',', $rvb).','.self::n($opacite).')' : sprintf('#%02X%02X%02X', ...$rvb);
    }

    private function lireTheme(?DOMDocument $maitre, ?string $partie): void
    {
        $this->theme = [];
        $theme = $partie ? $this->archive->xml($partie) : null;
        foreach ($theme ? $this->tous('//a:clrScheme/*', $theme) : [] as $couleur) {
            $valeur = $this->un('./a:srgbClr', $couleur)?->getAttribute('val') ?? $this->un('./a:sysClr', $couleur)?->getAttribute('lastClr') ?? '';
            $this->theme[$couleur->localName] = $valeur;
        }
        $correspondances = $maitre ? $this->un('/p:sldMaster/p:clrMap', $maitre) : null;
        foreach (['bg1' => 'lt1', 'tx1' => 'dk1', 'bg2' => 'lt2', 'tx2' => 'dk2'] as $nom => $defaut) {
            $this->theme[$nom] = $this->theme[$correspondances?->getAttribute($nom) ?: $defaut] ?? '';
        }
    }

    private function source(?DOMElement $blip): ?string
    {
        if ($blip === null) {
            return null;
        }
        $partie = $this->liens[$blip->getAttributeNS(self::R, 'embed')]['cible'] ?? '';
        $type = self::IMAGES[TypeFichier::extension($partie)] ?? null;
        $contenu = $type === null || $this->octets <= 0 ? null : $this->archive->partie($partie, $this->octets);
        if ($contenu === null) {
            return null;
        }
        $this->octets -= strlen($contenu);

        return 'data:'.$type.';base64,'.base64_encode($contenu);
    }

    /**
     * @param  array<string, array{type: string, cible: string}>  $liens
     */
    private function reliee(array $liens, string $type): ?string
    {
        foreach ($liens as $lien) {
            if ($lien['type'] === $type) {
                return $lien['cible'];
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- Outils

    private function un(string $requete, ?DOMNode $noeud): ?DOMElement
    {
        return $noeud === null ? null : ($this->tous($requete, $noeud)[0] ?? null);
    }

    /**
     * @return list<DOMElement>
     */
    private function tous(string $requete, DOMNode $noeud): array
    {
        $document = $noeud instanceof DOMDocument ? $noeud : $noeud->ownerDocument;
        $trouves = $this->chemin($document)->query($requete, $noeud);

        return $trouves === false ? [] : array_values(array_filter(iterator_to_array($trouves), fn (DOMNode $n): bool => $n instanceof DOMElement));
    }

    private function chemin(DOMDocument $document): DOMXPath
    {
        $cle = spl_object_id($document);
        if (! isset($this->chemins[$cle]) || $this->chemins[$cle]->document !== $document) {
            $chemin = new DOMXPath($document);
            foreach (self::ESPACES as $prefixe => $adresse) {
                $chemin->registerNamespace($prefixe, $adresse);
            }
            // Quelques documents suffisent : diapositive, disposition, modèle, thème.
            $this->chemins = array_slice($this->chemins, -8, preserve_keys: true) + [$cle => $chemin];
        }

        return $this->chemins[$cle];
    }

    /** Longueur du fichier (EMU) en part de la largeur affichée. */
    private function cqw(float|int $emu): string
    {
        return self::n(100 * $emu / $this->largeur).'cqw';
    }

    private function points(float $points): string
    {
        return $this->cqw($points * 12700);
    }

    private static function n(float $valeur): string
    {
        return rtrim(rtrim(number_format($valeur, 3, '.', ''), '0'), '.') ?: '0';
    }
}

<?php

namespace Modules\Integrations\Tests\Concerns;

use ZipArchive;

/**
 * Petit classeur Excel fictif : libellés, cases colorées, formules, liste
 * imposée, cases fusionnées et une partie inconnue qui doit traverser intacte.
 */
trait FabriqueClasseur
{
    /**
     * @param  array<string, string>  $cases  Contenu XML de cases à remplacer, par repère
     */
    private function classeur(array $cases = [], bool $protegee = false): string
    {
        $cases += [
            'A1' => '<c r="A1" t="s"><v>0</v></c>',
            'A2' => '<c r="A2" t="s"><v>1</v></c>', 'B2' => '<c r="B2" s="1"/>',
            'A3' => '<c r="A3" t="inlineStr"><is><t>Date de création</t></is></c>', 'B3' => '<c r="B3" s="2"/>',
            'A4' => '<c r="A4" t="inlineStr"><is><t>Régime</t></is></c>', 'B4' => '<c r="B4" s="1"/>',
            'A5' => '<c r="A5" t="inlineStr"><is><t>Montant HT</t></is></c>', 'B5' => '<c r="B5" s="1"/>',
            'A6' => '<c r="A6" t="inlineStr"><is><t>TVA</t></is></c>', 'B6' => '<c r="B6" s="1"><f>B5*0.18</f><v>999</v></c>',
            'A7' => '<c r="A7" t="inlineStr"><is><t>Téléphone</t></is></c>', 'B7' => '<c r="B7" s="3"/>',
            'A9' => '<c r="A9" t="inlineStr"><is><t>Ville</t></is></c>', 'C9' => '<c r="C9" t="inlineStr"><is><t>Bouaké</t></is></c>',
        ];
        $lignes = '';
        foreach (collect($cases)->sortKeys()->groupBy(fn (string $xml, string $ref): int => (int) preg_replace('/\D/', '', $ref), preserveKeys: true)->sortKeys() as $numero => $ligne) {
            $lignes .= "<row r=\"{$numero}\" spans=\"1:3\">".$ligne->sortKeys()->implode('').'</row>';
        }
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $entete = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $parties = [
            '[Content_Types].xml' => $entete.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/></Types>',
            '_rels/.rels' => $entete.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/_rels/workbook.xml.rels' => $entete.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>',
            'xl/workbook.xml' => $entete."<workbook {$ns}><sheets><sheet name=\"Fiche client\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/sharedStrings.xml' => $entete.'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>FICHE CLIENT</t></si><si><r><t>Raison </t></r><r><t>sociale</t></r></si></sst>',
            'xl/styles.xml' => $entete.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0"/><xf numFmtId="0" fillId="2" applyFill="1" applyProtection="1"><protection locked="0"/></xf><xf numFmtId="14" fillId="2" applyFill="1" applyNumberFormat="1"/><xf numFmtId="49" fillId="2" applyFill="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => $entete."<worksheet {$ns}><dimension ref=\"A1:C9\"/><sheetData>{$lignes}</sheetData>".($protegee ? '<sheetProtection sheet="1"/>' : '').'<mergeCells count="1"><mergeCell ref="B2:C2"/></mergeCells><dataValidations count="1"><dataValidation type="list" sqref="B4"><formula1>"Réel normal,Micro"</formula1></dataValidation></dataValidations></worksheet>',
            'xl/vbaProject.bin' => 'partie inconnue de Donalde',
        ];

        $chemin = tempnam(sys_get_temp_dir(), 'essai');
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::OVERWRITE);
        foreach ($parties as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        $zip->close();
        $contenu = (string) file_get_contents($chemin);
        unlink($chemin);

        return $contenu;
    }

    private function partie(string $contenu, string $nom): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'essai');
        file_put_contents($chemin, $contenu);
        $zip = new ZipArchive;
        $zip->open($chemin);
        $partie = (string) $zip->getFromName($nom);
        $zip->close();
        unlink($chemin);

        return $partie;
    }
}

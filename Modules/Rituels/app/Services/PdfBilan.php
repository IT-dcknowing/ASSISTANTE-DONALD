<?php

namespace Modules\Rituels\Services;

use Illuminate\Support\Carbon;
use Modules\Core\Support\Pdf\DocumentPdf;
use Modules\Rituels\Models\Bilan;

/**
 * Le bilan d'un mois en PDF, aux couleurs du cabinet.
 */
class PdfBilan
{
    /** Au-delà, la suite se lit dans l'application. */
    private const LIGNES_MAX = 40;

    public function fabriquer(Bilan $bilan): string
    {
        $c = $bilan->contenu + BilanDesActions::VIDE;
        $retards = array_values(array_filter($c['taches_ouvertes'], fn (array $t): bool => $t['retard']));
        $pdf = new DocumentPdf($bilan->titre(), 'Donalde pour DC-KNOWING · Confidentiel · Fait le '.$bilan->fait_le->translatedFormat('j F Y à H\hi'));
        $pdf->couverture('DC-KNOWING · Bilan mensuel', $bilan->titre(), ucfirst($bilan->periodeEnClair()).($c['boites'] !== [] ? ', '.count($c['boites']).' boîte'.(count($c['boites']) > 1 ? 's' : '').' mail' : ''));

        $pdf->chiffres([
            [(string) count($c['taches_faites']), 'Tâches faites', $c['taches_creees'].' ajoutée'.($c['taches_creees'] > 1 ? 's' : '').' ce mois-ci'],
            [(string) count($c['taches_ouvertes']), 'Restent à faire', $retards === [] ? 'aucune en retard' : count($retards).' en retard'],
            [(string) count($c['projets']), 'Projets suivis', ($n = count(array_filter($c['projets'], fn (array $p): bool => $p['fini']))) > 0 ? $n.' terminé'.($n > 1 ? 's' : '') : 'en cours'],
            [(string) $c['recus'], 'Mails reçus', "dont {$c['automatiques']} automatiques"],
            [(string) count($c['non_traites']), 'Mails à traiter', $this->urgences($c['non_traites'])],
        ]);

        $pdf->encadre('L’essentiel', $c['synthese'] ?? BilanDuMois::phrase($c));
        if ($c['synthese'] !== null) {
            $pdf->paragraphe(BilanDuMois::phrase($c), 9, DocumentPdf::GRIS);
        }
        if (($reserve = BilanDuMois::reserve($c)) !== null) {
            $pdf->paragraphe($reserve, 9, DocumentPdf::ROUGE);
        }

        $this->liste($pdf, 'Ce qui a été fait', [['Tâche faite', .62], ['Pôle', .2], ['Le', .18]], $c['taches_faites'], fn (array $t): array => ['*'.$this->propre($t['titre']), $t['pole'], $this->jour($t['le'])], 'Aucune tâche n’a été notée comme faite ce mois-ci.');
        $this->liste($pdf, 'Ce qui reste à faire', [['Tâche', .62], ['Pôle', .2], ['Prévue le', .18]], $c['taches_ouvertes'], fn (array $t): array => [$this->propre($t['titre']), $t['pole'], $t['le'] === null ? 'Sans date' : ($t['retard'] ? '!' : '').$this->jour($t['le'])], 'Aucune tâche ne reste ouverte.');
        if ($c['taches_reportees'] > 0) {
            $pdf->paragraphe($c['taches_reportees'].' tâche'.($c['taches_reportees'] > 1 ? 's remises' : ' remise').' à plus tard pendant le mois.', 9, DocumentPdf::GRIS);
        }
        $this->liste($pdf, 'Plans d’action', [['Projet', .32], ['État', .14], ['Prochaine action', .38], ['Prévue le', .16]], $c['projets'], fn (array $p): array => ['*'.$this->propre($p['titre']), $p['etat'], $this->propre($p['suite'] ?? ($p['fini'] ? '' : 'Pas encore fixée')), ($p['retard'] ? '!' : '').$this->jour($p['suite_le'])]);
        $this->liste($pdf, 'Objectifs', [['Objectif', .62], ['Où l’on en est', .2], ['Pour le', .18]], $c['objectifs'], fn (array $o): array => ['*'.$this->propre($o['titre']), $o['etat'], $this->jour($o['avant'])]);
        $this->liste($pdf, 'Clients : échéances traitées', [['Client', .4], ['Échéance', .42], ['Traitée le', .18]], $c['missions'], fn (array $m): array => ['*'.$this->propre($m['client']), $this->propre($m['titre']), $this->jour($m['le'])]);
        $this->liste($pdf, 'Réunions et rendez-vous', [['Le', .14], ['Réunion', .36], ['Ce qui a été décidé', .5]], $c['reunions'], fn (array $r): array => [$this->jour($r['le']), '*'.$this->propre($r['titre']), $this->propre(implode(' ; ', array_slice($r['decisions'], 0, 3)))]);
        $this->liste($pdf, 'Travaux rendus par Donalde', [['Travail', .82], ['Le', .18]], $c['travaux'], fn (array $t): array => ['*'.$this->propre($t['titre']), $this->jour($t['le'])]);
        $this->liste($pdf, 'Habitudes', [['Habitude', .7], ['Tenue', .3]], $c['habitudes'], fn (array $h): array => ['*'.$this->propre($h['titre']), "{$h['tenus']} jour".($h['tenus'] > 1 ? 's' : '')." sur {$h['prevus']}"]);
        if ($c['aussi'] !== []) {
            $pdf->paragraphe('Aussi ce mois-ci : '.implode(', ', $c['aussi']).'.', 9, DocumentPdf::GRIS);
        }

        if ($c['sujets'] !== []) {
            $pdf->titre('Les sujets du mois');
            $pdf->tableau([['Sujet', .24], ['Ce qui s’est passé', .5], ['Où l’on en est', .26]], array_map(fn (array $s): array => ['*'.$s['titre'], $s['dit'], $s['etat']], $c['sujets']));
        }
        if ($c['clients'] !== []) {
            $pdf->titre('Clients qui ont écrit');
            $pdf->tableau([['Client', .56], ['Messages', .2], ['À traiter', .24]], array_map(fn (array $l): array => ['*'.$l['nom'], (string) $l['messages'], $l['ouverts'] > 0 ? '!'.$l['ouverts'] : 'Rien'], array_slice($c['clients'], 0, self::LIGNES_MAX)));
        }

        $this->mails($pdf, 'Mails : ce qui était urgent', $c['urgents'], fn (array $m): string => $m['suivi'] === 'a_traiter' ? '!À traiter' : 'Réglé');
        $this->mails($pdf, 'Mails : ce qui a été traité', $c['traites'], fn (array $m): string => $m['suivi'] === 'repondu' ? 'Répondu' : 'Réglé');
        $this->mails($pdf, 'Mails : ce qui n’est pas traité', $c['non_traites'], fn (array $m): string => match (true) {
            $m['echeance'] === null => 'Sans échéance',
            $m['echeance'] < $bilan->fait_le->toDateString() => '!Passée, '.$this->jour($m['echeance']),
            default => '*'.$this->jour($m['echeance']),
        }, 'Échéance');

        $pdf->titre('Planning proposé');
        if ($c['planning'] === []) {
            $pdf->paragraphe('Rien à prévoir pour l’instant.', 10, DocumentPdf::GRIS);
        } else {
            $pdf->paragraphe('Ce qui est déjà prévu garde sa date. Le reste est une proposition : rien n’entre dans vos tâches sans votre accord.', 9, DocumentPdf::GRIS);
            $pdf->tableau([['Jour', .2], ['À faire', .42], ['D’où cela vient', .24], ['', .14]], array_map(fn (array $p): array => [
                '*'.ucfirst($this->jour($p['jour'], 'D j M')).($p['heure'] !== null ? ', '.$p['heure'] : ''), $p['titre'], $p['pourquoi'],
                ! $p['a_prevoir'] ? 'Prévu' : ($p['tache_id'] !== null ? 'Ajouté' : '*Proposé'),
            ], array_slice($c['planning'], 0, self::LIGNES_MAX)));
        }

        return $pdf->contenu();
    }

    /**
     * @param  list<array<string, mixed>>  $mails
     * @param  callable(array<string, mixed>): string  $etat
     */
    private function mails(DocumentPdf $pdf, string $titre, array $mails, callable $etat, string $colonne = 'État'): void
    {
        $pdf->titre($titre);
        if ($mails === []) {
            $pdf->paragraphe('Aucun mail dans ce cas.', 10, DocumentPdf::GRIS);

            return;
        }
        $pdf->tableau([['Reçu', .11], ['De', .21], ['De quoi il s’agit', .46], [$colonne, .22]], array_map(
            fn (array $m): array => [$this->jour($m['recu_le']), '*'.$m['expediteur'], ltrim($m['dit'], '!*'), $etat($m)],
            array_slice($mails, 0, self::LIGNES_MAX),
        ));
        if (count($mails) > self::LIGNES_MAX) {
            $pdf->paragraphe('Et '.(count($mails) - self::LIGNES_MAX).' de plus, dans l’application.', 9, DocumentPdf::GRIS);
        }
    }

    /**
     * Un tableau, absent s'il n'a rien à montrer (sauf si une phrase est prévue pour le dire).
     *
     * @param  list<array{0: string, 1: float}>  $colonnes
     * @param  list<array<string, mixed>>  $elements
     * @param  callable(array<string, mixed>): list<string>  $ligne
     */
    private function liste(DocumentPdf $pdf, string $titre, array $colonnes, array $elements, callable $ligne, ?string $vide = null): void
    {
        if ($elements === [] && $vide === null) {
            return;
        }
        $pdf->titre($titre);
        if ($elements === []) {
            $pdf->paragraphe((string) $vide, 10, DocumentPdf::GRIS);

            return;
        }
        $pdf->tableau($colonnes, array_map($ligne, array_slice($elements, 0, self::LIGNES_MAX)));
        if (($reste = count($elements) - self::LIGNES_MAX) > 0) {
            $pdf->paragraphe("Et {$reste} de plus, dans l’application.", 9, DocumentPdf::GRIS);
        }
    }

    /**
     * « * » et « ! » en tête de cellule changent son style : un texte saisi ne doit pas le faire.
     */
    private function propre(string $texte): string
    {
        return ltrim($texte, '!* ');
    }

    /**
     * @param  list<array<string, mixed>>  $mails
     */
    private function urgences(array $mails): string
    {
        $urgents = count(array_filter($mails, fn (array $m): bool => $m['urgent']));

        return $mails === [] ? 'tout est réglé' : ($urgents === 0 ? 'aucun urgent' : $urgents.' urgent'.($urgents > 1 ? 's' : ''));
    }

    private function jour(?string $date, string $format = 'j M'): string
    {
        return $date === null ? '' : (string) preg_replace('/\b1 (?=\p{L})/u', '1er ', Carbon::parse($date)->translatedFormat($format));
    }
}

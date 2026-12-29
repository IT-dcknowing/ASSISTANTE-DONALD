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
        $c = $bilan->contenu;
        $pdf = new DocumentPdf($bilan->titre(), 'Donalde pour DC-KNOWING · Confidentiel · Fait le '.$bilan->fait_le->translatedFormat('j F Y à H\hi'));
        $pdf->couverture('DC-KNOWING · Bilan mensuel', $bilan->titre(), ucfirst($bilan->periodeEnClair()).($c['boites'] !== [] ? ', '.count($c['boites']).' boîte'.(count($c['boites']) > 1 ? 's' : '').' mail' : ''));

        $pdf->chiffres([
            [(string) $c['recus'], 'Mails reçus', "dont {$c['automatiques']} automatiques"],
            [(string) count($c['urgents']), 'Urgents', $this->regles($c['urgents'])],
            [(string) count($c['traites']), 'Traités', 'répondus ou réglés'],
            [(string) count($c['non_traites']), 'Non traités', 'attendent un retour'],
            [(string) count($c['taches_faites']), 'Tâches faites', 'dans l’application'],
        ]);

        $pdf->encadre('L’essentiel', $c['synthese'] ?? BilanDuMois::phrase($c));
        if ($c['synthese'] !== null) {
            $pdf->paragraphe(BilanDuMois::phrase($c), 9, DocumentPdf::GRIS);
        }
        if (($reserve = BilanDuMois::reserve($c)) !== null) {
            $pdf->paragraphe($reserve, 9, DocumentPdf::ROUGE);
        }

        if ($c['sujets'] !== []) {
            $pdf->titre('Ce qui s’est dit');
            $pdf->tableau([['Sujet', .24], ['Ce qui a été dit', .5], ['Où l’on en est', .26]], array_map(fn (array $s): array => ['*'.$s['titre'], $s['dit'], $s['etat']], $c['sujets']));
        }
        if ($c['clients'] !== []) {
            $pdf->titre('Clients qui ont écrit');
            $pdf->tableau([['Client', .56], ['Messages', .2], ['À traiter', .24]], array_map(fn (array $l): array => ['*'.$l['nom'], (string) $l['messages'], $l['ouverts'] > 0 ? '!'.$l['ouverts'] : 'Rien'], array_slice($c['clients'], 0, self::LIGNES_MAX)));
        }

        $this->mails($pdf, 'Ce qui était urgent', $c['urgents'], fn (array $m): string => $m['suivi'] === 'a_traiter' ? '!À traiter' : 'Réglé');
        $this->mails($pdf, 'Ce qui a été traité', $c['traites'], fn (array $m): string => $m['suivi'] === 'repondu' ? 'Répondu' : 'Réglé');
        $this->mails($pdf, 'Ce qui n’est pas traité', $c['non_traites'], fn (array $m): string => match (true) {
            $m['echeance'] === null => 'Sans échéance',
            $m['echeance'] < $bilan->fait_le->toDateString() => '!Passée, '.$this->jour($m['echeance']),
            default => '*'.$this->jour($m['echeance']),
        }, 'Échéance');

        $pdf->titre('Dans l’application');
        if ($c['taches_faites'] === []) {
            $pdf->paragraphe('Aucune tâche n’a été notée comme faite ce mois-ci.', 10, DocumentPdf::GRIS);
        } else {
            $pdf->tableau([['Tâche faite', .62], ['Pôle', .2], ['Le', .18]], array_map(fn (array $t): array => [$t['titre'], $t['pole'], $this->jour($t['le'])], array_slice($c['taches_faites'], 0, self::LIGNES_MAX)));
        }
        if ($c['reunions_tenues'] > 0) {
            $pdf->paragraphe($c['reunions_tenues'].' réunion'.($c['reunions_tenues'] > 1 ? 's' : '').' ou rendez-vous dans l’agenda sur la période.', 9, DocumentPdf::GRIS);
        }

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
     * @param  list<array<string, mixed>>  $urgents
     */
    private function regles(array $urgents): string
    {
        $ouverts = count(array_filter($urgents, fn (array $m): bool => $m['suivi'] === 'a_traiter'));

        return $urgents === [] ? 'aucun ce mois-ci' : ($ouverts === 0 ? 'tous réglés' : "{$ouverts} encore à traiter");
    }

    private function jour(?string $date, string $format = 'j M'): string
    {
        return $date === null ? '' : (string) preg_replace('/\b1 (?=\p{L})/u', '1er ', Carbon::parse($date)->translatedFormat($format));
    }
}

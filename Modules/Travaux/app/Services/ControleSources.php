<?php

namespace Modules\Travaux\Services;

use Illuminate\Support\Str;
use Modules\Core\Support\OrdreProprietaire;
use Modules\Travaux\Enums\NiveauPreuve;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Support\FaitsCites;
use Modules\Travaux\Support\TrouvaillesWeb;

/**
 * Recontrôle chaque élément contre les pages réellement vues : un lien que la
 * recherche n'a pas rendu est retiré, un élément sans source aussi, et un taux,
 * un article, une date ou un montant que la source ne porte pas est masqué.
 *
 * @phpstan-type Fiche array{titre: string, organisme: string, nature: string, date_publication: ?string, date_effet: ?string, echeance: ?string, ce_qui_change: string, pour_qui: string, reserve: ?string, niveau: string, motif: ?string, passage: ?string, a_controler: list<string>, sources: list<array{adresse: string, titre: string, lue: bool, officielle: bool}>}
 */
class ControleSources
{
    public const MASQUE = '[non confirmé par la source]';

    private const TEXTES = ['titre' => 200, 'ce_qui_change' => 1500, 'pour_qui' => 500, 'reserve' => 600];

    private const DATES = ['date_publication', 'date_effet', 'echeance'];

    /**
     * @return array{fiches: list<Fiche>, ecartees: int}
     */
    public function controler(TrouvaillesWeb $trouvailles, TypeRecherche $type): array
    {
        $fiches = [];
        $ecartees = 0;
        foreach ($trouvailles->elements as $element) {
            $fiche = is_array($element) ? $this->fiche($element, $trouvailles, $type) : null;
            $fiche === null ? $ecartees++ : $fiches[] = $fiche;
        }

        $ordre = array_map(fn (NiveauPreuve $n): string => $n->value, NiveauPreuve::cases());
        usort($fiches, fn (array $a, array $b): int => [array_search($a['niveau'], $ordre, true), $b['date_publication'] ?? ''] <=> [array_search($b['niveau'], $ordre, true), $a['date_publication'] ?? '']);

        return ['fiches' => $fiches, 'ecartees' => $ecartees];
    }

    /**
     * @param  array<string, mixed>  $element
     * @return ?Fiche
     */
    private function fiche(array $element, TrouvaillesWeb $trouvailles, TypeRecherche $type): ?array
    {
        $sources = $pages = $passages = [];
        foreach ((array) ($element['sources'] ?? []) as $source) {
            $adresse = is_array($source) ? trim((string) ($source['adresse'] ?? '')) : '';
            $page = $trouvailles->pages[TrouvaillesWeb::cle($adresse)] ?? null;
            if ($page === null || preg_match('#^https?://#i', $page['adresse']) !== 1 || isset($pages[$page['adresse']])) {
                continue;
            }
            $pages[$page['adresse']] = $page;
            // L'adresse gardée est celle rendue par la recherche, pas celle recopiée par le modèle.
            $sources[] = ['adresse' => $page['adresse'], 'titre' => Str::limit($page['titre'] !== '' ? $page['titre'] : $page['adresse'], 160), 'lue' => $page['lue'], 'officielle' => self::estOfficielle($page['adresse'])];
            $passages[$page['adresse']] = trim((string) ($source['passage'] ?? ''));
        }
        if ($sources === [] || trim((string) ($element['titre'] ?? '')) === '' || trim((string) ($element['ce_qui_change'] ?? '')) === '') {
            return null;
        }

        $texte = implode("\n", array_column($pages, 'texte'));
        $pdfSansTexte = array_filter($pages, fn (array $p): bool => $p['lue'] && $p['pdf']) !== [];
        [$passage, $prouves] = $this->passages($passages, $pages);

        $fiche = ['organisme' => Str::limit(trim((string) ($element['organisme'] ?? '')), 120), 'nature' => Str::limit(trim((string) ($element['nature'] ?? '')), 60)];
        $connus = FaitsCites::dans($texte);
        foreach (array_filter(array_column($pages, 'date')) as $date) {
            $connus += FaitsCites::dans((string) $date);
        }
        $aControler = [];
        $masques = 0;
        foreach (self::TEXTES as $champ => $max) {
            $fiche[$champ] = Str::limit(trim((string) ($element[$champ] ?? '')), $max);
            // La réserve dit justement ce qui n'est pas sûr : elle passe par le même contrôle, comme le reste.
            foreach (FaitsCites::dans($fiche[$champ]) as $cle => $ecrit) {
                if (FaitsCites::confirme($cle, $connus)) {
                    continue;
                }
                if ($pdfSansTexte) {
                    $aControler[$ecrit] = true;
                } else {
                    $fiche[$champ] = str_replace($ecrit, self::MASQUE, $fiche[$champ]);
                    $masques++;
                }
            }
        }
        foreach (self::DATES as $champ) {
            $date = $this->date($element[$champ] ?? null);
            if ($date !== null && ! FaitsCites::confirme(FaitsCites::cleJour($date), $connus)) {
                if ($pdfSansTexte) {
                    $aControler[date('d/m/Y', (int) strtotime($date))] = true;
                } else {
                    $date = null;
                    $masques++;
                }
            }
            $fiche[$champ] = $date;
        }

        [$niveau, $motif] = $this->niveau($sources, $pages, $prouves, $type, $masques);

        return [
            ...$fiche,
            'reserve' => $fiche['reserve'] !== '' ? $fiche['reserve'] : null,
            'niveau' => $niveau->value,
            'motif' => $motif,
            'passage' => $passage,
            'a_controler' => array_slice(array_keys($aControler), 0, 12),
            'sources' => array_slice($sources, 0, 5),
        ];
    }

    /**
     * Passages recopiés par le modèle : gardés seulement s'ils sont mot pour mot dans la page.
     *
     * @param  array<string, string>  $passages
     * @param  array<string, array{texte: string, lue: bool, pdf: bool}>  $pages
     * @return array{0: ?string, 1: list<string>} premier passage retrouvé, adresses où un passage l'a été
     */
    private function passages(array $passages, array $pages): array
    {
        $premier = null;
        $prouves = [];
        foreach ($passages as $adresse => $passage) {
            $cherche = OrdreProprietaire::normaliser($passage);
            if (mb_strlen($cherche) >= 15 && str_contains(OrdreProprietaire::normaliser($pages[$adresse]['texte']), $cherche)) {
                $prouves[] = $adresse;
                $premier ??= Str::limit($passage, 300);
            }
        }

        return [$premier, $prouves];
    }

    /**
     * @param  list<array{adresse: string, titre: string, lue: bool, officielle: bool}>  $sources
     * @param  array<string, array{lue: bool, pdf: bool}>  $pages
     * @param  list<string>  $prouves
     * @return array{0: NiveauPreuve, 1: ?string}
     */
    private function niveau(array $sources, array $pages, array $prouves, TypeRecherche $type, int $masques): array
    {
        $lues = array_values(array_filter($sources, fn (array $s): bool => $s['lue']));
        if ($lues === []) {
            return [NiveauPreuve::AVerifier, 'La page n’a pas pu être ouverte : seul le résultat de recherche a été vu.'];
        }

        // Un PDF a été lu page par page, mais l'application n'en a pas le texte : le passage ne se recontrôle pas.
        $solides = array_values(array_filter($lues, fn (array $s): bool => in_array($s['adresse'], $prouves, true) || $pages[$s['adresse']]['pdf']));
        if ($solides === []) {
            return [NiveauPreuve::AVerifier, 'Le passage cité n’a pas été retrouvé mot pour mot dans la page.'];
        }
        $motif = $masques > 0 ? 'Un chiffre, un article ou une date absent de la source a été retiré.' : null;
        if (array_filter($solides, fn (array $s): bool => $s['officielle']) !== []) {
            return [NiveauPreuve::Officiel, $motif];
        }

        return [$type === TypeRecherche::Fiscal ? NiveauPreuve::Rapporte : NiveauPreuve::Lu, $motif];
    }

    private function date(mixed $valeur): ?string
    {
        return is_string($valeur) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $valeur : null;
    }

    public static function estOfficielle(string $adresse): bool
    {
        $hote = mb_strtolower((string) parse_url($adresse, PHP_URL_HOST));
        foreach ((array) config('travaux.veille.officiels', []) as $domaine) {
            if ($hote === $domaine || str_ends_with($hote, '.'.$domaine)) {
                return true;
            }
        }

        return false;
    }
}

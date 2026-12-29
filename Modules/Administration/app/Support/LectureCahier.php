<?php

namespace Modules\Administration\Support;

use Illuminate\Support\Str;

/**
 * Lit un document Markdown partie par partie et le rend en texte simple :
 * mêmes mots, sans le code, les gabarits ni la mise en forme.
 */
class LectureCahier
{
    /** @var array<int, array<string, list<string>>> texte par section « ## N. » puis par partie « ### … » */
    private array $sections = [];

    public function __construct(string $markdown)
    {
        $section = null;
        $partie = '';
        $dansCode = false;

        foreach (preg_split('/\R/u', $markdown) ?: [] as $ligne) {
            if (str_starts_with(ltrim($ligne), '```')) {
                $dansCode = ! $dansCode;

                continue;
            }
            if ($dansCode) {
                continue;
            }
            if (preg_match('/^## (?:(\d+)\.)?/', $ligne, $m) === 1) {
                $section = isset($m[1]) ? (int) $m[1] : null;
                $partie = '';
            } elseif (preg_match('/^###+ (.+)$/u', $ligne, $m) === 1) {
                $partie = trim($m[1]);
                if ($section !== null) {
                    $this->sections[$section][$partie] ??= [];
                }
            } elseif ($section !== null) {
                $this->sections[$section][$partie][] = $ligne;
            }
        }
    }

    /**
     * Lignes d'une partie, désignée par le début de son titre ('' : avant la première partie).
     *
     * @param  bool  $parColonne  chaque colonne d'un tableau est une liste à part, sans lien d'une rangée à l'autre
     * @return ?list<string> null si la partie n'est plus dans le document
     */
    public function lignes(int $section, string $partie, bool $parColonne = false): ?array
    {
        foreach ($this->sections[$section] ?? [] as $titre => $lignes) {
            $titre = (string) $titre;
            if ($partie === '' ? $titre === '' : Str::startsWith($titre, $partie)) {
                $texte = $this->enClair($lignes, $parColonne);

                return $texte === [] ? null : $texte;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lignes
     * @return list<string> une ligne par paragraphe, élément de liste ou rangée de tableau
     */
    private function enClair(array $lignes, bool $parColonne): array
    {
        $propres = [];
        $entetes = null;
        $colonnes = [];

        foreach ($lignes as $ligne) {
            $ligne = trim($ligne);
            if ($colonnes !== [] && ! str_starts_with($ligne, '|')) {
                array_push($propres, ...$colonnes);
                $colonnes = [];
            }
            if ($ligne === '' || str_contains($ligne, 'embedded content')) {
                $entetes = null;

                continue;
            }
            if (! str_starts_with($ligne, '|')) {
                $entetes = null;
                $propres[] = $this->nettoyer($ligne);

                continue;
            }

            $cellules = array_map($this->nettoyer(...), explode('|', trim($ligne, '|')));
            if ($entetes === null) {
                $entetes = $cellules;
            } elseif (preg_match('/^[\s|:-]+$/', $ligne) !== 1) {
                if (! $parColonne) {
                    $propres[] = $this->rangee($entetes, $cellules);

                    continue;
                }
                foreach (array_filter($cellules, filled(...)) as $i => $cellule) {
                    $colonnes[$i] = isset($colonnes[$i]) ? "{$colonnes[$i]} ; {$cellule}" : "- {$entetes[$i]} : {$cellule}";
                }
            }
        }

        return [...$propres, ...$colonnes];
    }

    /**
     * Une rangée de tableau se lit seule : chaque valeur garde le titre de sa colonne.
     *
     * @param  list<string>  $entetes
     * @param  list<string>  $cellules
     */
    private function rangee(array $entetes, array $cellules): string
    {
        $morceaux = [];
        foreach ($cellules as $i => $cellule) {
            if ($cellule !== '') {
                $morceaux[] = ($entetes[$i] ?? '') === '' ? $cellule : "{$entetes[$i]} : {$cellule}";
            }
        }

        return '- '.implode(' | ', $morceaux);
    }

    private function nettoyer(string $texte): string
    {
        $texte = preg_replace(['/\*\*(.+?)\*\*/u', '/\[([^\]]+)\]\((https?:[^)\s]+)\)/u'], ['$1', '$1 ($2)'], $texte) ?? $texte;

        return trim(preg_replace('/\\\\([_\[\]*])/u', '$1', $texte) ?? $texte);
    }
}

<?php

namespace Modules\Core\Support;

use Closure;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Registre des rubriques des rituels (briefing, relance, rapport, préparation).
 *
 * Chaque module fournit sa rubrique ; le module Rituels les assemble.
 * Une rubrique renvoie null quand elle n'a rien à dire.
 */
class Rubriques
{
    /** @var array<string, array{rituels: list<string>, fabrique: Closure, ordre: int}> */
    private array $rubriques = [];

    /**
     * @param  list<string>  $rituels  briefing | relance | rapport | preparation
     * @param  Closure(string, Carbon): (array{titre: string, lignes: list<string>, alerte?: bool, externe?: bool}|null)  $fabrique  « externe » : lignes tirées de messages de tiers
     */
    public function ajouter(string $cle, array $rituels, Closure $fabrique, int $ordre = 50): void
    {
        $this->rubriques[$cle] = compact('rituels', 'fabrique', 'ordre');
    }

    /**
     * @return list<array{cle: string, titre: string, lignes: list<string>, alerte: bool, externe: bool}>
     */
    public function pour(string $rituel, Carbon $jour): array
    {
        $rubriques = array_filter($this->rubriques, fn (array $r): bool => in_array($rituel, $r['rituels'], true));
        uasort($rubriques, fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        $resultat = [];
        foreach ($rubriques as $cle => $rubrique) {
            try {
                $contenu = ($rubrique['fabrique'])($rituel, $jour->copy());
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }
            if ($contenu !== null) {
                $resultat[] = ['cle' => $cle, 'titre' => $contenu['titre'], 'lignes' => $contenu['lignes'], 'alerte' => $contenu['alerte'] ?? false, 'externe' => $contenu['externe'] ?? false];
            }
        }

        return $resultat;
    }
}

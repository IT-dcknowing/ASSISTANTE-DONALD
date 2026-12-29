<?php

namespace Modules\Integrations\Services;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Support\FaitsCites;
use Modules\Core\Support\OrdreProprietaire;
use Modules\Integrations\Models\Remplissage;
use Modules\Integrations\Support\ClasseurXlsx;
use RuntimeException;

/**
 * Dernier mot avant d'écrire : la case doit accepter la valeur, et la valeur se
 * retrouver dans ce que la personne a donné. Sinon la case reste vide, et c'est dit.
 *
 * @phpstan-import-type Modif from Remplissage
 * @phpstan-import-type Vide from Remplissage
 */
class ControleSaisies
{
    private const SAISIES_MAX = 500;

    /** Mots de liaison qui peuvent être ajoutés sans rien inventer. */
    private const LIAISONS = ['de', 'du', 'des', 'la', 'le', 'les', 'et', 'en', 'au', 'aux', 'pour', 'par', 'sur', 'un', 'une'];

    /**
     * @param  array{ecritures: list<array<string, mixed>>, vides: list<array<string, mixed>>}  $proposition
     * @param  string  $corpus  Tout ce que la personne a écrit, joint ou fait chercher
     * @return array{modifs: list<Modif>, vides: list<Vide>}
     */
    public function controler(ClasseurXlsx $classeur, array $proposition, string $corpus): array
    {
        $faits = FaitsCites::dans($corpus);
        $mots = array_flip(explode(' ', OrdreProprietaire::normaliser($corpus)));
        $modifs = [];
        $vides = [];

        foreach (array_slice($proposition['ecritures'], 0, self::SAISIES_MAX) as $saisie) {
            $libelle = Str::limit(trim((string) ($saisie['libelle'] ?? '')), 120);
            $feuille = $classeur->feuille((string) ($saisie['feuille'] ?? ''));
            $ref = strtoupper(str_replace('$', '', trim((string) ($saisie['cellule'] ?? ''))));
            try {
                if ($feuille === null) {
                    throw new RuntimeException('feuille introuvable');
                }
                $ref = $classeur->ancre($feuille, $ref);
                $case = $classeur->lire($feuille, $ref);
                $valeur = $this->interpreter($saisie, $case);
                $this->verifier($saisie, $valeur, $case, $corpus, $faits, $mots);
            } catch (RuntimeException $exception) {
                $vides[] = ['feuille' => (string) ($feuille ?? $saisie['feuille'] ?? ''), 'cellule' => $ref, 'libelle' => $libelle, 'raison' => $exception->getMessage()];

                continue;
            }

            if ($case['type'] !== 'vide' && $case['valeur'] === $valeur['affiche']) {
                continue;
            }
            $modifs["{$feuille}!{$ref}"] = [
                'feuille' => $feuille, 'cellule' => $ref, 'libelle' => $libelle,
                ...$valeur,
                'avant' => ['type' => $case['type'], 'affiche' => $case['valeur'], 'brut' => $case['brut']],
                'origine' => Str::limit(trim((string) ($saisie['origine'] ?? '')), 160),
                'format' => $case['format'],
            ];
        }

        foreach (array_slice($proposition['vides'], 0, 100) as $vide) {
            $feuille = $classeur->feuille((string) ($vide['feuille'] ?? ''));
            $ref = strtoupper(trim((string) ($vide['cellule'] ?? '')));
            // Une case déjà remplie n'a pas à être annoncée comme vide.
            if ($feuille !== null && preg_match('/^[A-Z]{1,3}[1-9]\d{0,6}$/', $ref) === 1 && ! isset($modifs["{$feuille}!{$ref}"]) && $classeur->lire($feuille, $classeur->ancre($feuille, $ref))['type'] === 'vide') {
                $vides[] = ['feuille' => $feuille, 'cellule' => $ref, 'libelle' => Str::limit(trim((string) $vide['libelle']), 120), 'raison' => Str::limit(trim((string) $vide['raison']), 200)];
            }
        }

        return ['modifs' => array_values($modifs), 'vides' => collect($vides)->unique(fn (array $v): string => $v['feuille'].'!'.$v['cellule'])->values()->all()];
    }

    /**
     * @param  array<string, mixed>  $saisie
     * @param  array<string, mixed>  $case
     * @return array{type: string, valeur: string|float|bool, affiche: string}
     */
    private function interpreter(array $saisie, array $case): array
    {
        $ecrit = trim((string) ($saisie['valeur'] ?? ''));
        if ($case['formule'] !== null) {
            throw new RuntimeException('la case contient une formule, laissée intacte');
        }
        if ($case['verrouillee']) {
            throw new RuntimeException('la case est verrouillée dans le fichier');
        }
        if ($ecrit === '' || mb_strlen($ecrit) > 5000) {
            throw new RuntimeException('valeur non donnée');
        }
        if ($case['choix'] !== null) {
            $choix = collect($case['choix'])->first(fn (string $c): bool => OrdreProprietaire::normaliser($c) === OrdreProprietaire::normaliser($ecrit));

            return $choix === null
                ? throw new RuntimeException('« '.Str::limit($ecrit, 40).' » n’est pas dans la liste imposée : '.Str::limit(implode(', ', $case['choix']), 120))
                : (is_numeric($choix) ? ['type' => 'nombre', 'valeur' => (float) $choix, 'affiche' => $choix] : ['type' => 'texte', 'valeur' => $choix, 'affiche' => $choix]);
        }

        $type = $saisie['type'] ?? 'texte';
        if ($type === 'date') {
            $jour = DateTimeImmutable::createFromFormat('!Y-m-d', $ecrit);
            if ($jour === false || $jour->format('Y-m-d') !== $ecrit) {
                throw new RuntimeException('date incomplète');
            }

            return $case['format'] === 'texte'
                ? ['type' => 'texte', 'valeur' => $jour->format('d/m/Y'), 'affiche' => $jour->format('d/m/Y')]
                : ['type' => 'date', 'valeur' => $ecrit, 'affiche' => $jour->format('d/m/Y')];
        }
        if ($type === 'booleen') {
            $vrai = in_array(OrdreProprietaire::normaliser($ecrit), ['vrai', 'oui', 'true', '1', 'x'], true);

            return ['type' => 'booleen', 'valeur' => $vrai, 'affiche' => $vrai ? 'VRAI' : 'FAUX'];
        }
        if ($type === 'nombre' && $case['format'] !== 'texte') {
            $faits = FaitsCites::dans($ecrit);
            $cle = (string) array_key_first($faits);
            $signe = str_starts_with($ecrit, '-') || str_starts_with($ecrit, '−') ? -1 : 1;
            if (count($faits) !== 1 || preg_match('/^(?:nombre|taux):(.+)$/', $cle, $m) !== 1) {
                throw new RuntimeException('« '.Str::limit($ecrit, 40).' » n’est pas un nombre');
            }
            $nombre = $signe * (float) $m[1];
            if (str_starts_with($cle, 'taux:') || ($case['format'] === 'pourcentage' && abs($nombre) >= 1)) {
                return ['type' => 'pourcentage', 'valeur' => $nombre / 100, 'affiche' => self::ecrireNombre($nombre).' %'];
            }

            return ['type' => 'nombre', 'valeur' => $nombre, 'affiche' => self::ecrireNombre($nombre)];
        }

        return ['type' => 'texte', 'valeur' => $ecrit, 'affiche' => $ecrit];
    }

    /**
     * @param  array<string, mixed>  $saisie
     * @param  array{type: string, valeur: string|float|bool, affiche: string}  $valeur
     * @param  array<string, mixed>  $case
     * @param  array<string, string>  $faits
     * @param  array<string, int>  $mots
     */
    private function verifier(array $saisie, array $valeur, array $case, string $corpus, array $faits, array $mots): void
    {
        $trouvee = match ($valeur['type']) {
            'date' => $this->dateDonnee((string) $valeur['valeur'], $corpus, $faits),
            'nombre', 'pourcentage' => $this->nombreDonne(abs((float) $valeur['valeur']) * ($valeur['type'] === 'pourcentage' ? 100 : 1), $faits),
            'booleen' => $this->extraitDonne($saisie, $corpus),
            default => $this->texteDonne((string) $valeur['valeur'], $corpus, $mots) || ($case['choix'] !== null && $this->extraitDonne($saisie, $corpus)),
        };
        if (! $trouvee) {
            throw new RuntimeException('valeur non donnée dans votre demande');
        }
    }

    /**
     * @param  array<string, string>  $faits
     */
    private function nombreDonne(float $nombre, array $faits): bool
    {
        foreach (array_keys($faits) as $cle) {
            [$genre, $valeur] = explode(':', (string) $cle, 2);
            if (in_array($genre, ['nombre', 'taux', 'numero', 'article'], true) && abs((float) $valeur - $nombre) < 0.0001) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $faits
     */
    private function dateDonnee(string $iso, string $corpus, array $faits): bool
    {
        $jour = Carbon::parse($iso);
        $texte = OrdreProprietaire::normaliser($corpus);
        foreach (['aujourd hui' => 0, 'date du jour' => 0, 'demain' => 1, 'hier' => -1] as $mot => $ecart) {
            if (str_contains($texte, $mot) && $jour->isSameDay(today()->addDays($ecart))) {
                return true;
            }
        }

        return FaitsCites::confirme(FaitsCites::cleJour($iso), $faits)
            // « le 15 janvier », dit sans année : celle en cours ou la suivante.
            || (isset($faits['jour:0000-'.$jour->format('m-d')]) && in_array($jour->year, [today()->year, today()->year + 1], true));
    }

    /**
     * Chaque mot, chaque nombre du texte figure dans ce qui a été donné.
     *
     * @param  array<string, int>  $mots
     */
    private function texteDonne(string $texte, string $corpus, array $mots): bool
    {
        $chiffres = fn (string $t): string => (string) preg_replace('/(?<=\d)[\s.\-\/\x{00A0}\x{202F}]+(?=\d)/u', '', $t);
        $corpusChiffres = $chiffres($corpus);
        foreach (explode(' ', OrdreProprietaire::normaliser($chiffres($texte))) as $mot) {
            if ($mot === '' || isset($mots[$mot]) || in_array($mot, self::LIAISONS, true)) {
                continue;
            }
            $connu = preg_match('/\d/', $mot) === 1
                ? str_contains(OrdreProprietaire::normaliser($corpusChiffres), $mot)
                : mb_strlen($mot) >= 5 && collect(array_keys($mots))->contains(fn (int|string $m): bool => strlen((string) $m) >= 5 && (str_starts_with((string) $m, substr($mot, 0, -1)) || str_starts_with($mot, substr((string) $m, 0, -1))));
            if (! $connu) {
                return false;
            }
        }

        return true;
    }

    /**
     * Case à cocher ou choix imposé : la valeur se déduit de mots réellement donnés.
     *
     * @param  array<string, mixed>  $saisie
     */
    private function extraitDonne(array $saisie, string $corpus): bool
    {
        $extrait = OrdreProprietaire::normaliser((string) ($saisie['extrait'] ?? ''));

        return mb_strlen($extrait) >= 3 && str_contains(' '.OrdreProprietaire::normaliser($corpus).' ', " {$extrait} ");
    }

    private static function ecrireNombre(float $nombre): string
    {
        return rtrim(rtrim(number_format($nombre, 4, ',', ' '), '0'), ',');
    }
}

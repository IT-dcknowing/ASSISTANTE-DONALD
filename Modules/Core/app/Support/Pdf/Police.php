<?php

namespace Modules\Core\Support\Pdf;

use RuntimeException;

/**
 * Police TrueType de la charte, lue une fois : largeurs des lettres et
 * description à inscrire dans le PDF.
 */
final class Police
{
    /** @var array<int, int> code Unicode => numéro du dessin */
    private array $dessins = [];

    /** @var list<int> */
    private array $largeurs = [];

    /** @var array<int, int> dessins utilisés => code Unicode */
    public array $utilises = [];

    public readonly string $contenu;

    private int $unites;

    /** @var array{boite: list<int>, montee: int, descente: int, capitale: int} */
    public readonly array $mesures;

    public function __construct(public readonly string $nom)
    {
        $contenu = @file_get_contents(module_path('Core', "resources/polices/{$nom}.ttf"));
        if ($contenu === false) {
            throw new RuntimeException("Police {$nom} introuvable.");
        }
        $this->contenu = $contenu;

        $tables = [];
        for ($i = 0, $n = $this->u16(4); $i < $n; $i++) {
            $tables[substr($contenu, 12 + 16 * $i, 4)] = $this->u32(20 + 16 * $i);
        }

        $this->unites = $this->u16($tables['head'] + 18);
        $echelle = fn (int $v): int => (int) round($v * 1000 / $this->unites);
        $this->mesures = [
            'boite' => array_map(fn (int $k): int => $echelle($this->s16($tables['head'] + $k)), [36, 38, 40, 42]),
            'montee' => $echelle($this->s16($tables['hhea'] + 4)),
            'descente' => $echelle($this->s16($tables['hhea'] + 6)),
            'capitale' => $echelle($this->u16($tables['OS/2']) >= 2 ? $this->s16($tables['OS/2'] + 88) : 700),
        ];

        $connues = $this->u16($tables['hhea'] + 34);
        for ($i = 0, $n = $this->u16($tables['maxp'] + 4); $i < $n; $i++) {
            $this->largeurs[] = $echelle($this->u16($tables['hmtx'] + 4 * min($i, $connues - 1)));
        }

        $this->lireDessins($tables['cmap']);
    }

    /**
     * Largeur d'un texte, en points, à cette taille.
     */
    public function largeur(string $texte, float $taille): float
    {
        $total = 0;
        foreach (mb_str_split($texte) as $lettre) {
            $total += $this->largeurs[$this->dessin($lettre)] ?? 0;
        }

        return $total * $taille / 1000;
    }

    /**
     * Texte tel que le PDF l'attend : numéros des dessins, en hexadécimal.
     */
    public function encoder(string $texte): string
    {
        $code = '';
        foreach (mb_str_split($texte) as $lettre) {
            $dessin = $this->dessin($lettre);
            $this->utilises[$dessin] = mb_ord($lettre);
            $code .= sprintf('%04X', $dessin);
        }

        return $code;
    }

    /**
     * @return list<int>
     */
    public function largeurs(): array
    {
        return $this->largeurs;
    }

    private function dessin(string $lettre): int
    {
        // Une lettre absente de la police s'écrit sans son accent, ou comme un point d'interrogation.
        return $this->dessins[mb_ord($lettre)] ?? $this->dessins[mb_ord((string) (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $lettre) ?: '?')[0])] ?? $this->dessins[63] ?? 0;
    }

    private function lireDessins(int $cmap): void
    {
        for ($i = 0, $n = $this->u16($cmap + 2); $i < $n; $i++) {
            $table = $cmap + $this->u32($cmap + 8 + 8 * $i);
            if ($this->u16($table) !== 4) {
                continue;
            }
            $segments = intdiv($this->u16($table + 6), 2);
            $fins = $table + 14;
            $debuts = $fins + 2 * $segments + 2;
            $ecarts = $debuts + 2 * $segments;
            $decalages = $ecarts + 2 * $segments;
            for ($s = 0; $s < $segments; $s++) {
                $decalage = $this->u16($decalages + 2 * $s);
                for ($code = $this->u16($debuts + 2 * $s), $fin = $this->u16($fins + 2 * $s); $code <= $fin && $code !== 0xFFFF; $code++) {
                    $dessin = $decalage === 0 ? $code : $this->u16($decalages + 2 * $s + $decalage + 2 * ($code - $this->u16($debuts + 2 * $s)));
                    $dessin = $dessin === 0 && $decalage !== 0 ? 0 : ($dessin + $this->u16($ecarts + 2 * $s)) & 0xFFFF;
                    if ($dessin !== 0) {
                        $this->dessins[$code] = $dessin;
                    }
                }
            }

            return;
        }

        throw new RuntimeException("Police {$this->nom} illisible.");
    }

    private function u16(int $position): int
    {
        return unpack('n', $this->contenu, $position)[1];
    }

    private function s16(int $position): int
    {
        return ($v = $this->u16($position)) > 0x7FFF ? $v - 0x10000 : $v;
    }

    private function u32(int $position): int
    {
        return unpack('N', $this->contenu, $position)[1];
    }
}

<?php

namespace Modules\Travaux\Support;

/**
 * Ce que la recherche a rapporté, avant contrôle.
 */
final class TrouvaillesWeb
{
    /** @var list<array<string, mixed>> Éléments tels que rédigés par le moteur */
    public array $elements = [];

    public ?string $bilan = null;

    public ?string $erreur = null;

    public float $dollars = 0.0;

    /** @var array<string, array{adresse: string, titre: string, lue: bool, texte: string, pdf: bool, date: ?string}> Pages vues, par adresse normalisée */
    public array $pages = [];

    public static function cle(string $adresse): string
    {
        $adresse = (string) preg_replace('~^https?://(www\.)?|[?&]utm_[^&#]*|#.*$~i', '', trim($adresse));

        return mb_strtolower(rtrim(rawurldecode($adresse), '/'));
    }

    public function apercevoir(string $adresse, string $titre, ?string $date): void
    {
        $this->pages[self::cle($adresse)] ??= ['adresse' => $adresse, 'titre' => $titre, 'lue' => false, 'texte' => '', 'pdf' => false, 'date' => $date];
    }

    public function lire(string $adresse, ?string $titre, string $texte, bool $pdf): void
    {
        $this->apercevoir($adresse, (string) $titre, null);
        $page = &$this->pages[self::cle($adresse)];
        $page['lue'] = true;
        $page['pdf'] = $pdf;
        $page['titre'] = $page['titre'] !== '' ? $page['titre'] : (string) $titre;
        $page['texte'] = trim($page['texte']."\n".$texte);
    }

    /**
     * Passage recopié par l'API elle-même (et non par le modèle) : il vaut texte de la page.
     */
    public function citer(?string $adresse, ?string $titre, string $passage): void
    {
        $cle = $adresse !== null ? self::cle($adresse) : null;
        if ($cle === null) {
            // Une citation de PDF ne donne que le titre du document : elle ne compte que s'il est unique.
            $memes = array_keys(array_filter($this->pages, fn (array $p): bool => $p['lue'] && filled($titre) && $p['titre'] === $titre));
            $cle = count($memes) === 1 ? $memes[0] : null;
        }
        if ($cle !== null && isset($this->pages[$cle])) {
            $this->pages[$cle]['texte'] = trim($this->pages[$cle]['texte']."\n".$passage);
        }
    }
}

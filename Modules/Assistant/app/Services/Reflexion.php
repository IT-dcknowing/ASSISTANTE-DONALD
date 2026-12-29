<?php

namespace Modules\Assistant\Services;

use Modules\Assistant\Support\TexteReflexion;

/**
 * Fil de la réflexion de Donalde pour une réponse : ce que l'API résume de sa
 * réflexion et ce qu'elle fait vraiment, dans l'ordre où cela arrive. Rien
 * n'y est inventé : sans réflexion reçue ni action lancée, le fil reste vide.
 */
class Reflexion
{
    private const LIGNES_MAX = 80;

    private const CARACTERES_MAX = 6000;

    /** @var list<array{type: 'pensee'|'geste', texte: string}> */
    private array $lignes = [];

    /** Texte reçu pour la pensée en cours d'écriture. */
    private string $brut = '';

    public function __construct(private SuiviReponse $suivi, private string $prenom = '') {}

    /** Un morceau de réflexion vient d'arriver. */
    public function penser(string $morceau): void
    {
        if ($morceau === '') {
            return;
        }
        $this->brut .= $morceau;
        // Une phrase ne s'affiche que terminée : inutile de tout relire à chaque syllabe.
        if (preg_match('/[.!?…\n]/u', $morceau) === 1 || str_ends_with(rtrim($this->brut), '.')) {
            $this->suivi->fil($this->avecPenseeEnCours(false));
        }
    }

    /** La pensée en cours est complète. */
    public function conclurePensee(): void
    {
        $this->lignes = $this->avecPenseeEnCours(true);
        $this->brut = '';
        $this->suivi->fil($this->lignes, aussitot: true);
    }

    /** Une remarque complète, écrite entre deux actions. */
    public function noter(string $texte): void
    {
        $this->conclurePensee();
        $this->brut = $texte;
        $this->conclurePensee();
    }

    /** Une action part vraiment. */
    public function faire(string $geste): void
    {
        $this->suivi->etape($geste);
        $derniere = end($this->lignes);
        if ($derniere !== false && $derniere === ['type' => 'geste', 'texte' => $geste]) {
            return;
        }
        $this->lignes = $this->borner([...$this->lignes, ['type' => 'geste', 'texte' => $geste]]);
        $this->suivi->fil($this->lignes, aussitot: true);
    }

    /**
     * @return list<array{type: 'pensee'|'geste', texte: string}>
     */
    public function lignes(): array
    {
        return $this->lignes;
    }

    /**
     * Reprend le fil où il en était avant une demande interrompue, qui repart de zéro.
     *
     * @param  list<array{type: 'pensee'|'geste', texte: string}>  $lignes
     */
    public function revenirA(array $lignes): void
    {
        $this->lignes = $lignes;
        $this->brut = '';
        $this->suivi->fil($lignes, aussitot: true);
    }

    /**
     * @return ?array{lignes: list<array{type: 'pensee'|'geste', texte: string}>, secondes: int}
     */
    public function bilan(): ?array
    {
        return $this->lignes === [] ? null : ['lignes' => $this->lignes, 'secondes' => $this->suivi->secondes()];
    }

    /**
     * @return list<array{type: 'pensee'|'geste', texte: string}>
     */
    private function avecPenseeEnCours(bool $finie): array
    {
        $texte = $this->brut === '' ? '' : TexteReflexion::pour($this->brut, $this->prenom, $finie);
        if (mb_strlen($texte) > self::CARACTERES_MAX) {
            $texte = mb_substr($texte, 0, self::CARACTERES_MAX).'…';
        }

        return $texte === '' ? $this->lignes : $this->borner([...$this->lignes, ['type' => 'pensee', 'texte' => $texte]]);
    }

    /**
     * @param  list<array{type: 'pensee'|'geste', texte: string}>  $lignes
     * @return list<array{type: 'pensee'|'geste', texte: string}>
     */
    private function borner(array $lignes): array
    {
        return array_slice($lignes, -self::LIGNES_MAX);
    }
}

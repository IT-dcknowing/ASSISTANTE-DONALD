<?php

namespace Modules\Assistant\Contracts;

/**
 * Synthèse vocale : Donalde répond à voix haute (voix clonée si configurée).
 */
interface SyntheseVocale
{
    public function estConfiguree(): bool;

    /**
     * Renvoie l'audio MP3 du texte.
     */
    public function synthetiser(string $texte): string;
}

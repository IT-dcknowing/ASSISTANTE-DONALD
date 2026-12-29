<?php

namespace Modules\Assistant\Tests\Concerns;

use Modules\Assistant\Services\PiecesJointes;
use Modules\Core\Contracts\OutilDonalde;

/**
 * Outil fictif qui prépare un fichier à remettre avec la réponse.
 */
class FichierDEssai implements OutilDonalde
{
    public function __construct(private PiecesJointes $pieces) {}

    public function nom(): string
    {
        return 'fichier_d_essai';
    }

    public function description(): string
    {
        return 'Essai';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => (object) []];
    }

    public function executer(array $parametres): array
    {
        return ['ok' => true, 'fichiers_remis' => [$this->pieces->rangerProduit('contenu', 'fiche rempli.xlsx', 'application/zip')]];
    }
}

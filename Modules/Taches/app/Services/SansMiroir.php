<?php

namespace Modules\Taches\Services;

use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Models\Tache;

/**
 * Sans application de l'équipe : les tâches vivent dans Donalde seulement.
 */
class SansMiroir implements MiroirTaches
{
    public function verifier(array $noms): array
    {
        return ['ok' => true];
    }

    public function confier(Tache $tache, ?array $noms = null, ?bool $copier = null): void {}

    public function envoyer(Tache $tache): ?string
    {
        return null;
    }

    public function etat(Tache $tache): ?array
    {
        return null;
    }
}

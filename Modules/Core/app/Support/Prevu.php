<?php

namespace Modules\Core\Support;

use Illuminate\Support\Carbon;

/**
 * Une chose prévue à une date connue : rendez-vous, tâche, paiement, rituel.
 */
class Prevu
{
    /** Renseigné par le registre. */
    public string $domaine = '';

    public string $icone = 'horloge';

    /**
     * @param  bool  $touteLaJournee  la date compte, pas l'heure
     */
    public function __construct(
        public readonly string $titre,
        public readonly Carbon $quand,
        public readonly string $lien,
        public readonly ?string $detail = null,
        public readonly bool $touteLaJournee = false,
    ) {}
}

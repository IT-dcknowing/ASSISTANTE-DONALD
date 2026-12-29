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
     * @param  ?string  $texte  ce qu'il faut savoir, montré quand on déplie la ligne
     * @param  string  $bouton  ce que fait le lien
     */
    public function __construct(
        public readonly string $titre,
        public readonly Carbon $quand,
        public readonly string $lien,
        public readonly ?string $detail = null,
        public readonly bool $touteLaJournee = false,
        public readonly ?string $texte = null,
        public readonly string $bouton = 'Voir le détail',
    ) {}

    public function cle(): string
    {
        return md5($this->domaine.$this->titre.$this->quand->toDateTimeString().$this->lien);
    }
}

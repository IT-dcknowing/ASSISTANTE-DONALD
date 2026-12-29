<?php

namespace Modules\Core\Support;

use Closure;
use Illuminate\Support\Carbon;

/**
 * Un point à suivre, recalculé à chaque lecture par sa source : il disparaît
 * de lui-même dès que la situation est réglée dans son module.
 */
class PointAttention
{
    /** Renseigné par le registre. */
    public string $source = '';

    public string $domaine = '';

    public ?Carbon $reporteAu = null;

    /**
     * @param  string  $cle  identifiant stable ; y mettre l'échéance fait revenir le point à l'échéance suivante
     * @param  bool  $haute  retard, menace ou urgence : passe devant
     * @param  bool  $immediat  à signaler tout de suite, sans attendre le rappel groupé
     * @param  ?Carbon  $rappelDes  moment à partir duquel le rappeler ; null : listé, jamais rappelé
     * @param  list<ActionProposee>  $actions
     * @param  ?Closure(): array{ok: bool, message?: string, resume?: string, erreur?: string, lien?: ?string}  $regler  ce que fait « C'est réglé » dans le module ; null : le point peut seulement être mis de côté
     * @param  ?string  $discret  version sans nom ni détail, pour l'écran verrouillé du téléphone
     * @param  ?string  $bouton  libellé d'un bouton qui ouvre le lien, quand le geste se fait là-bas
     * @param  ?string  $annonce  texte complet de la notification quand le point y est seul ; par défaut, le détail
     * @param  ?Carbon  $echeance  date qui classe le point par temps restant ; null : rien à attendre, seulement une décision
     * @param  bool  $aUneHeure  l'heure de l'échéance compte, pas seulement le jour
     * @param  bool  $aVenir  échéance qui approche sans rien réclamer : montrée dans « À suivre », jamais comptée ni rappelée
     */
    public function __construct(
        public readonly string $cle,
        public readonly string $titre,
        public readonly string $lien,
        public readonly ?string $detail = null,
        public readonly bool $haute = false,
        public readonly bool $immediat = false,
        public readonly ?Carbon $rappelDes = null,
        public readonly int $relanceHeures = 48,
        public readonly array $actions = [],
        public readonly ?Closure $regler = null,
        public readonly ?string $discret = null,
        public readonly ?string $annonce = null,
        public readonly ?string $bouton = null,
        public readonly ?Carbon $echeance = null,
        public readonly bool $aUneHeure = false,
        public readonly bool $aVenir = false,
    ) {}

    /**
     * Simple nouvelle, déjà annoncée : rien à faire, à confirmer ni à surveiller.
     */
    public function estUneInformation(): bool
    {
        return ! $this->haute && $this->echeance === null && $this->rappelDes === null
            && $this->actions === [] && $this->regler === null && $this->bouton === null;
    }

    public function reste(): ?TempsRestant
    {
        return $this->echeance === null ? null : new TempsRestant($this->echeance, $this->aUneHeure);
    }

    public function ligne(): string
    {
        return $this->titre.($this->detail ? ' · '.$this->detail : '');
    }

    public function action(string $cle): ?ActionProposee
    {
        foreach ($this->actions as $action) {
            if ($action->cle === $cle) {
                return $action;
            }
        }

        return null;
    }
}

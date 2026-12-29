<?php

namespace Modules\Core\Support;

use Closure;

/**
 * Prochaine étape que Donalde propose pour un point à suivre. Rien n'est fait
 * tant que le propriétaire ne l'a pas demandée (bouton ou discussion).
 */
class ActionProposee
{
    /**
     * @param  Closure(): array{ok: bool, message?: string, resume?: string, erreur?: string, lien?: ?string}  $executer
     * @param  ?string  $apercu  ce que l'action va créer (ex. texte d'une réponse)
     * @param  bool  $clot  le point est réglé une fois l'action faite
     */
    public function __construct(
        public readonly string $cle,
        public readonly string $libelle,
        public readonly Closure $executer,
        public readonly string $icone = 'check',
        public readonly ?string $apercu = null,
        public readonly bool $clot = true,
    ) {}

    /**
     * Action confiée à un outil déjà déclaré par un module.
     *
     * @param  array<string, mixed>  $parametres
     */
    public static function parOutil(string $cle, string $libelle, string $outil, array $parametres, string $icone = 'check', bool $clot = true): self
    {
        return new self($cle, $libelle, fn (): array => app(Outils::class)->get($outil)->executer($parametres), $icone, clot: $clot);
    }
}

<?php

namespace Modules\Core\Support;

use App\Models\User;
use Closure;
use Modules\Core\Enums\Role;

/**
 * Contexte de la demande en cours, transmis aux outils de Donalde : la
 * conversation, le message qui a déclenché l'appel, son auteur vérifié et le
 * texte qu'il a réellement écrit (sans pièces jointes ni message transféré).
 * Vide hors d'une discussion (agent de fond, rituels, résumés).
 */
class ContexteOutils
{
    private ?int $conversationId = null;

    private ?int $messageUtilisateurId = null;

    private ?int $messagePrecedentId = null;

    private ?User $auteur = null;

    private string $ordre = '';

    /**
     * @param  string  $ordre  Texte écrit ou dicté par l'auteur lui-même
     * @param  ?int  $messagePrecedentId  Message utilisateur précédent de la même conversation
     */
    public function definir(int $conversationId, int $messageUtilisateurId, ?User $auteur = null, string $ordre = '', ?int $messagePrecedentId = null): void
    {
        $this->conversationId = $conversationId;
        $this->messageUtilisateurId = $messageUtilisateurId;
        $this->auteur = $auteur;
        $this->ordre = $ordre;
        $this->messagePrecedentId = $messagePrecedentId;
    }

    public function effacer(): void
    {
        $this->conversationId = null;
        $this->messageUtilisateurId = null;
        $this->messagePrecedentId = null;
        $this->auteur = null;
        $this->ordre = '';
    }

    /**
     * Exécute une action hors de toute discussion : même lancé pendant une
     * discussion (file d'attente synchrone), l'agent de fond n'hérite pas de
     * l'ordre du propriétaire.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    public function horsDiscussion(Closure $action): mixed
    {
        $avant = [$this->conversationId, $this->messageUtilisateurId, $this->messagePrecedentId, $this->auteur, $this->ordre];
        $this->effacer();

        try {
            return $action();
        } finally {
            [$this->conversationId, $this->messageUtilisateurId, $this->messagePrecedentId, $this->auteur, $this->ordre] = $avant;
        }
    }

    public function conversationId(): ?int
    {
        return $this->conversationId;
    }

    public function messageUtilisateurId(): ?int
    {
        return $this->messageUtilisateurId;
    }

    public function messagePrecedentId(): ?int
    {
        return $this->messagePrecedentId;
    }

    public function auteur(): ?User
    {
        return $this->auteur;
    }

    /**
     * L'auteur du message en cours a-t-il lui-même écrit qu'il veut supprimer quelque chose ?
     */
    public function auteurDemandeSuppression(): bool
    {
        return $this->messageUtilisateurId !== null && $this->auteur !== null && (new OrdreProprietaire($this->ordre))->demandeSuppression();
    }

    /**
     * Ordre écrit par le propriétaire dans la discussion en cours, ou null si la
     * demande vient d'ailleurs (autre compte, agent de fond, rituel, contenu reçu).
     */
    public function ordreDuProprietaire(): ?OrdreProprietaire
    {
        if ($this->messageUtilisateurId === null || $this->auteur?->role !== Role::Proprietaire || ! $this->auteur->actif) {
            return null;
        }

        return new OrdreProprietaire($this->ordre);
    }

    /**
     * Ordre écrit par la personne qui parle à Donalde, quel que soit son rôle, ou
     * null hors d'une discussion. Sert aux actions que cette personne peut déjà
     * faire elle-même à l'écran.
     */
    public function ordreDeLAuteur(): ?OrdreProprietaire
    {
        return $this->messageUtilisateurId === null || ! $this->auteur?->actif ? null : new OrdreProprietaire($this->ordre);
    }
}

<?php

namespace Modules\Courriels\Enums;

/**
 * Ce qu'un courriel demande au propriétaire.
 */
enum AttenduCourriel: string
{
    case Rien = 'rien';
    case Reponse = 'reponse';
    case Document = 'document';
    case RendezVous = 'rendez_vous';
    case Paiement = 'paiement';
    case Action = 'action';

    public function libelle(): string
    {
        return match ($this) {
            self::Rien => 'Rien à faire',
            self::Reponse => 'Réponse attendue',
            self::Document => 'Document à fournir',
            self::RendezVous => 'Rendez-vous à confirmer',
            self::Paiement => 'Paiement demandé',
            self::Action => 'Action à faire',
        };
    }

    /**
     * Répondre suffit-il à clore la demande ? Un paiement ou une démarche
     * reste à faire même quand un message est parti.
     */
    public function estClosParUneReponse(): bool
    {
        return in_array($this, [self::Rien, self::Reponse, self::Document, self::RendezVous], true);
    }
}

<?php

namespace Modules\Courriels\Enums;

/**
 * Signaux d'alerte à remonter immédiatement au dirigeant (cahier §14).
 */
enum SignalCourriel: string
{
    case Fiscal = 'fiscal';
    case Social = 'social';
    case Juridique = 'juridique';
    case Insatisfaction = 'insatisfaction';
    case Impaye = 'impaye';

    public function libelle(): string
    {
        return match ($this) {
            self::Fiscal => 'Alerte fiscale',
            self::Social => 'Alerte sociale',
            self::Juridique => 'Alerte juridique',
            self::Insatisfaction => 'Client mécontent',
            self::Impaye => 'Impayé signalé',
        };
    }

    public function definition(): string
    {
        return match ($this) {
            self::Fiscal => 'avis de vérification, redressement, mise en demeure, avis de mise en recouvrement, avis à tiers détenteur, pénalité ou relance de la DGI',
            self::Social => 'mise en demeure, contrôle ou pénalité de la CNPS, du FDFP, de la CNAM ou de l’inspection du travail',
            self::Juridique => 'assignation, convocation, sommation, litige',
            self::Insatisfaction => 'client mécontent, qui menace de résilier ou de changer de cabinet, ou qui relance faute de réponse',
            self::Impaye => 'facture en retard de paiement, menace de coupure ou de suspension d’un service',
        };
    }
}

<?php

namespace Modules\Courriels\Enums;

use Modules\Core\Support\Configuration;

/**
 * État réel d'une boîte, d'après la dernière tentative de lecture.
 */
enum EtatBoite: string
{
    case EnAttente = 'en_attente';
    case NonReglee = 'non_reglee';
    case AConnecter = 'a_connecter';
    /** Accès saisi, mais jamais accepté jusqu'ici. */
    case AFinir = 'a_finir';
    case Connectee = 'connectee';
    case AReconnecter = 'a_reconnecter';
    case AVerifier = 'a_verifier';
    case EnPause = 'en_pause';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente, self::NonReglee, self::AFinir => Configuration::PAS_TERMINEE,
            self::AConnecter => 'À connecter',
            self::Connectee => 'Connectée',
            self::AReconnecter => 'À reconnecter',
            self::AVerifier => 'À vérifier',
            self::EnPause => 'En pause',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Connectee => 'b-ok',
            self::AReconnecter => 'b-alerte',
            self::AConnecter, self::AVerifier => 'b-attention',
            self::EnPause, self::EnAttente, self::NonReglee, self::AFinir => 'b-neutre',
        };
    }

    /**
     * Le geste suivant revient-il au propriétaire ?
     */
    public function attendLeProprietaire(): bool
    {
        return in_array($this, [self::AConnecter, self::AFinir, self::AReconnecter, self::AVerifier], true);
    }

    /**
     * L'équipe technique doit-elle d'abord régler quelque chose ?
     */
    public function attendLEquipeTechnique(): bool
    {
        return in_array($this, [self::EnAttente, self::NonReglee], true);
    }
}

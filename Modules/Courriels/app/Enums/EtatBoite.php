<?php

namespace Modules\Courriels\Enums;

/**
 * État réel d'une boîte, d'après la dernière tentative de lecture.
 */
enum EtatBoite: string
{
    case AConnecter = 'a_connecter';
    case Connectee = 'connectee';
    case AReconnecter = 'a_reconnecter';
    case AVerifier = 'a_verifier';
    case EnPause = 'en_pause';

    public function libelle(): string
    {
        return match ($this) {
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
            self::EnPause => 'b-neutre',
        };
    }
}

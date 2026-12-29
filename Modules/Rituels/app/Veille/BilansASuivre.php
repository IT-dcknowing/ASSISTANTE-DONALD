<?php

namespace Modules\Rituels\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;
use Modules\Rituels\Models\Bilan;
use Modules\Rituels\Services\BilanDuMois;
use Modules\Rituels\Services\EnvoiBilan;

/**
 * Un bilan fait par Donalde et pas encore ouvert.
 */
class BilansASuivre implements SourceDePoints
{
    public function __construct(private EnvoiBilan $envoi) {}

    public function points(): iterable
    {
        foreach (Bilan::query()->whereNull('vu_le')->where('fait_le', '>=', now()->subDays(10))->get() as $bilan) {
            $envoi = match (true) {
                $bilan->envoye_le !== null => " Le PDF est parti à {$bilan->envoye_a}.",
                $bilan->erreur_envoi !== null => ' Le PDF n’est pas parti par mail ; il est dans l’application.',
                $this->envoi->adresse() === null => ' Pour le recevoir aussi par mail, confirmez votre adresse dans Réglages.',
                default => '',
            };

            yield new PointAttention(
                cle: "bilan:{$bilan->mois}:{$bilan->fait_le->timestamp}",
                titre: $bilan->titre().' prêt',
                lien: route('bilans.index', ['mois' => $bilan->mois]),
                detail: BilanDuMois::phrase($bilan->contenu).$envoi,
                immediat: true,
                rappelDes: $bilan->fait_le->copy()->addDays(2),
                regler: function () use ($bilan): array {
                    $bilan->update(['vu_le' => now()]);

                    return ['ok' => true, 'resume' => $bilan->titre().' marqué comme lu.'];
                },
                discret: 'Votre bilan du mois est prêt',
                bouton: 'Ouvrir le bilan',
            );
        }
    }
}

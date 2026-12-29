<?php

namespace Modules\Courriels\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;
use Modules\Courriels\Models\ResumeAnciens;
use Modules\Courriels\Services\AnciensCourriels;

/**
 * Le résumé des anciens messages, écrit et pas encore ouvert.
 */
class ResumeDesAnciens implements SourceDePoints
{
    public function __construct(private AnciensCourriels $anciens) {}

    public function points(): iterable
    {
        $resume = ResumeAnciens::dernier();
        if ($resume === null || $resume->vu_le !== null || $resume->fait_le->lt(now()->subDays(10))) {
            return;
        }
        $attente = $this->anciens->enAttente()->count();

        yield new PointAttention(
            cle: "resume-anciens:{$resume->id}",
            titre: 'Le résumé de vos anciens mails est prêt',
            lien: route('courriels.anciens'),
            detail: ucfirst($resume->periodeEnClair()).', toutes boîtes réunies. '.match ($attente) {
                0 => 'Rien n’attend de votre part.',
                1 => 'Un mail attend encore quelque chose de vous.',
                default => "{$attente} mails attendent encore quelque chose de vous.",
            },
            immediat: true,
            rappelDes: $resume->fait_le->copy()->addDays(2),
            regler: function () use ($resume): array {
                $resume->update(['vu_le' => now()]);

                return ['ok' => true, 'resume' => 'Résumé des anciens mails marqué comme lu.'];
            },
            discret: 'Un résumé est prêt',
            bouton: 'Ouvrir le résumé',
        );
    }
}

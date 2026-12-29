<?php

namespace Modules\Finances\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\Fcfa;
use Modules\Core\Support\PointAttention;
use Modules\Finances\Models\Mouvement;
use Modules\Finances\Models\PaiementRecurrent;

/**
 * Paiements arrivés à échéance et mouvements proposés qui attendent une
 * validation. Aucune action sur l'argent d'ici : le point mène à l'écran
 * Finances, où le propriétaire décide.
 */
class FinancesASuivre implements SourceDePoints
{
    public function points(): iterable
    {
        $paiements = PaiementRecurrent::query()->where('actif', true)->orderBy('prochaine_echeance')->get()
            ->filter(fn (PaiementRecurrent $p): bool => $p->estARappeler() || $p->joursRestants() <= 10);

        foreach ($paiements as $paiement) {
            $jours = $paiement->joursRestants();

            yield new PointAttention(
                cle: "paiement:{$paiement->id}:{$paiement->prochaine_echeance->format('Ymd')}".($paiement->estARappeler() ? '' : ':en-vue'),
                titre: "{$paiement->libelle} : ".Fcfa::format($paiement->montant),
                lien: route('finances.paiements.index'),
                detail: match (true) {
                    $jours < 0 => 'Échéance dépassée depuis le '.$paiement->prochaine_echeance->translatedFormat('j F'),
                    $jours === 0 => 'À payer aujourd’hui',
                    default => 'À payer avant le '.$paiement->prochaine_echeance->translatedFormat('l j F'),
                },
                haute: $jours <= 0,
                rappelDes: $paiement->estARappeler() ? $paiement->prochaine_echeance->copy()->startOfDay() : null,
                echeance: $paiement->prochaine_echeance,
                aVenir: ! $paiement->estARappeler(),
            );
        }

        $aValider = Mouvement::query()->where('valide', false)->orderBy('id')->get(['id', 'montant', 'created_at']);
        if ($aValider->isNotEmpty()) {
            yield new PointAttention(
                cle: "mouvements:{$aValider->first()->id}",
                titre: $aValider->count() === 1 ? 'Un mouvement attend votre validation' : $aValider->count().' mouvements attendent votre validation',
                lien: route('finances.index'),
                detail: 'Total : '.Fcfa::format((int) $aValider->sum('montant')),
                rappelDes: $aValider->first()->created_at->copy()->addDays(2),
            );
        }
    }
}

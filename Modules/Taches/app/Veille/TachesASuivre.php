<?php

namespace Modules\Taches\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;

/**
 * Tâches en retard et tâches « en attente » dont personne ne donne de
 * nouvelles. Celles du jour sont déjà dans le briefing et les relances.
 */
class TachesASuivre implements SourceDePoints
{
    private const JOURS_SANS_NOUVELLES = 7;

    public function points(): iterable
    {
        $retards = Tache::query()->ouvertes()->where('echeance_at', '<', today())->parPriorite()->limit(30)->get();
        foreach ($retards as $tache) {
            yield $this->enRetard($tache);
        }

        $attentes = Tache::query()->where('statut', StatutTache::EnAttente->value)
            ->where('updated_at', '<=', now()->subDays(self::JOURS_SANS_NOUVELLES))
            ->where(fn ($q) => $q->whereNull('echeance_at')->orWhere('echeance_at', '>=', today()))
            ->oldest('updated_at')->limit(15)->get();
        foreach ($attentes as $tache) {
            yield $this->sansNouvelles($tache);
        }
    }

    private function enRetard(Tache $tache): PointAttention
    {
        $demain = $tache->echeance_at->copy()->setDateFrom(today()->addDay());
        $actions = [ActionProposee::parOutil('demain', 'Reporter à demain', 'mettre_a_jour_tache', ['id' => $tache->id, 'reporter_a' => $demain->toIso8601String()], 'report')];
        if ($tache->reports >= 2) {
            $actions[] = ActionProposee::parOutil('abandonner', 'Abandonner', 'mettre_a_jour_tache', ['id' => $tache->id, 'statut' => StatutTache::Abandonnee->value], 'fermer');
        }

        return new PointAttention(
            cle: "tache:{$tache->id}:{$tache->echeance_at->format('Ymd')}",
            titre: $tache->titre,
            lien: route('taches.edit', $tache),
            detail: 'En retard depuis le '.$tache->echeance_at->translatedFormat('j F')
                .($tache->reports >= 2 ? ", déjà reportée {$tache->reports} fois : à découper, à confier ou à abandonner" : ''),
            haute: in_array($tache->priorite, [Priorite::Urgente, Priorite::Haute], true),
            rappelDes: $tache->echeance_at->copy()->addDay()->startOfDay(),
            actions: $actions,
            regler: ActionProposee::parOutil('faite', '', 'mettre_a_jour_tache', ['id' => $tache->id, 'statut' => StatutTache::Faite->value])->executer,
        );
    }

    private function sansNouvelles(Tache $tache): PointAttention
    {
        $jours = (int) $tache->updated_at->diffInDays(now());

        return new PointAttention(
            cle: "tache-attente:{$tache->id}:{$tache->updated_at->format('Ymd')}",
            titre: 'Sans nouvelles : '.$tache->titre,
            lien: route('taches.edit', $tache),
            detail: 'En attente'.($tache->interlocuteur ? ' de '.$tache->interlocuteur : '')." depuis {$jours} jours",
            rappelDes: $tache->updated_at->copy()->addDays(self::JOURS_SANS_NOUVELLES),
            relanceHeures: 96,
            actions: [ActionProposee::parOutil('relancer', 'Prévoir la relance demain', 'mettre_a_jour_tache', ['id' => $tache->id, 'reporter_a' => today()->addDay()->setTime(9, 0)->toIso8601String()], 'report')],
            regler: ActionProposee::parOutil('faite', '', 'mettre_a_jour_tache', ['id' => $tache->id, 'statut' => StatutTache::Faite->value])->executer,
        );
    }
}

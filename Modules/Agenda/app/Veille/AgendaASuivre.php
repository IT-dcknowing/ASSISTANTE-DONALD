<?php

namespace Modules\Agenda\Veille;

use Modules\Agenda\Models\Evenement;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;

/**
 * Rendez-vous dans la demi-heure, et rendez-vous qui se chevauchent dans la semaine.
 */
class AgendaASuivre implements SourceDePoints
{
    public function points(): iterable
    {
        $imminents = Evenement::query()->where('toute_journee', false)
            ->whereBetween('debut_at', [now(), now()->addMinutes(30)])->orderBy('debut_at')->get();

        foreach ($imminents as $evenement) {
            yield new PointAttention(
                cle: "evenement:{$evenement->id}:{$evenement->debut_at->format('YmdHi')}",
                titre: 'Rendez-vous imminent : '.$evenement->titre,
                lien: route('agenda.index'),
                detail: 'Prévu à '.$evenement->debut_at->format('H\hi').($evenement->lieu ? ' · '.$evenement->lieu : ''),
                haute: true,
                immediat: true,
            );
        }

        yield from $this->chevauchements();
    }

    /**
     * @return iterable<PointAttention>
     */
    private function chevauchements(): iterable
    {
        $evenements = Evenement::query()->where('toute_journee', false)
            ->whereBetween('debut_at', [now(), now()->addDays(7)])->orderBy('debut_at')->limit(100)->get()->values();

        foreach ($evenements as $rang => $premier) {
            foreach ($evenements->slice($rang + 1) as $second) {
                if ($second->debut_at->gte($premier->finEffective())) {
                    break;
                }
                // Le même rendez-vous saisi deux fois (ou synchronisé) n'est pas un conflit.
                if (mb_strtolower($premier->titre) === mb_strtolower($second->titre)) {
                    continue;
                }

                yield new PointAttention(
                    cle: "conflit:{$premier->id}:{$second->id}:{$second->debut_at->format('YmdHi')}",
                    titre: "Deux rendez-vous se chevauchent : « {$premier->titre} » et « {$second->titre} »",
                    lien: route('agenda.index'),
                    detail: ucfirst($second->debut_at->translatedFormat('l j F')).', le second commence à '.$second->debut_at->format('H\hi').' avant la fin du premier',
                    haute: $premier->creneau_protege || $second->creneau_protege || $second->debut_at->lte(now()->addDay()->endOfDay()),
                    rappelDes: now(),
                );
            }
        }
    }
}

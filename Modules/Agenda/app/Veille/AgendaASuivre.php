<?php

namespace Modules\Agenda\Veille;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\LectureGoogle;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Contracts\SourceDeRappels;
use Modules\Core\Models\Setting;
use Modules\Core\Support\PointAttention;
use Modules\Core\Support\RappelPrevu;

/**
 * Rendez-vous proches (délai réglable, 30 minutes par défaut), rendez-vous qui
 * se chevauchent dans la semaine, et Google Agenda qui ne répond plus.
 */
class AgendaASuivre implements SourceDePoints, SourceDeRappels
{
    /**
     * Délai de prévenance, commun à la cloche, au téléphone et à Google Agenda.
     */
    public static function minutesAvant(): int
    {
        return min(720, max(5, (int) Setting::lire('agenda.rappel_minutes', 30)));
    }

    public function points(): iterable
    {
        yield from $this->googleMuet();

        $imminents = Evenement::query()->rendezVous()->where('toute_journee', false)
            ->whereBetween('debut_at', [now(), now()->addMinutes(self::minutesAvant())])->orderBy('debut_at')->get();

        foreach ($imminents as $evenement) {
            yield new PointAttention(
                cle: $this->cle($evenement),
                titre: 'Rendez-vous : '.$evenement->titre,
                lien: route('agenda.index'),
                detail: $this->detail($evenement),
                haute: true,
                immediat: true,
                discret: $this->discret($evenement),
            );
        }

        yield from $this->chevauchements();
    }

    public function rappels(Carbon $jusqua): iterable
    {
        $minutes = self::minutesAvant();
        $evenements = Evenement::query()->rendezVous()->where('toute_journee', false)
            ->where('debut_at', '>', now()->addMinutes($minutes))
            ->where('debut_at', '<=', $jusqua->copy()->addMinutes($minutes))
            ->orderBy('debut_at')->limit(50)->get();

        foreach ($evenements as $evenement) {
            yield new RappelPrevu(
                $this->cle($evenement),
                $evenement->debut_at->copy()->subMinutes($minutes),
                'Rendez-vous : '.$evenement->titre,
                $this->detail($evenement),
                $this->discret($evenement),
                route('agenda.index'),
            );
        }
    }

    private function cle(Evenement $evenement): string
    {
        return "evenement:{$evenement->id}:{$evenement->debut_at->format('YmdHi')}";
    }

    private function detail(Evenement $evenement): string
    {
        return 'Prévu à '.$evenement->debut_at->format('H\hi').($evenement->lieu ? ' · '.$evenement->lieu : '');
    }

    private function discret(Evenement $evenement): string
    {
        return 'Rendez-vous à '.$evenement->debut_at->format('H\hi');
    }

    /**
     * Google ne répond plus, sans avoir refusé l'accès : sans cette alerte, des rendez-vous manqueraient en
     * silence. Un accès refusé est signalé aussitôt par ComptesAReconnecter, avec le bouton pour le compte.
     *
     * @return iterable<PointAttention>
     */
    private function googleMuet(): iterable
    {
        $depuis = Cache::get(LectureGoogle::PANNE);
        if ($depuis === null || Carbon::createFromTimestamp((int) $depuis)->gt(now()->subHours(3))
            || collect(app(PlacesAgenda::class)->etat())->contains('refusee', true)) {
            return;
        }

        yield new PointAttention(
            cle: 'agenda-google:'.$depuis,
            titre: 'Je ne lis plus Google Agenda',
            lien: route('core.mes-connexions'),
            detail: 'Google ne me répond pas depuis plusieurs heures : les rendez-vous ajoutés là-bas ne me parviennent plus. L’état de vos comptes est dans Connexions.',
            haute: true,
            immediat: true,
            discret: 'Google Agenda ne répond plus',
        );
    }

    /**
     * @return iterable<PointAttention>
     */
    private function chevauchements(): iterable
    {
        $evenements = Evenement::query()->rendezVous()->where('toute_journee', false)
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

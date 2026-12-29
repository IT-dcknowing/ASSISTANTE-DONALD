<?php

namespace Modules\Taches\Veille;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Contracts\SourceDeRappels;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Core\Support\RappelPrevu;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Taches\Services\PlanDuJour;

/**
 * Tâches en retard, tâches « en attente » dont personne ne donne de nouvelles,
 * et rappels à l'heure dite : tâche du jour qui a une heure, créneau du plan.
 */
class TachesASuivre implements SourceDePoints, SourceDeRappels
{
    private const JOURS_SANS_NOUVELLES = 7;

    private const MINUTES_AVANT = 30;

    private const JOURS_D_AVANCE = 10;

    public function __construct(private PlanDuJour $plan) {}

    public function points(): iterable
    {
        foreach ($this->alHeure(now(), now()->addMinutes(self::MINUTES_AVANT)) as $tache) {
            yield new PointAttention(
                cle: $this->cleHeure($tache),
                titre: 'À faire pour '.$tache->echeance_at->format('H\hi').' : '.$tache->titre,
                lien: route('taches.show', $tache),
                detail: $tache->interlocuteur ? 'Avec '.$tache->interlocuteur : null,
                haute: true,
                immediat: true,
                actions: [$this->reporterADemain($tache)],
                regler: $this->marquerFaite($tache),
                discret: 'Tâche à terminer pour '.$tache->echeance_at->format('H\hi'),
                echeance: $tache->echeance_at,
                aUneHeure: true,
            );
        }

        foreach ($this->plan->creneaux() as $creneau) {
            if ($creneau['debut']->isFuture() || $creneau['fin']->isPast()) {
                continue;
            }
            yield new PointAttention(
                cle: $this->cleCreneau($creneau),
                titre: 'C’est le moment : '.$creneau['tache']->titre,
                lien: route('taches.show', $creneau['tache']),
                detail: 'Je vous ai réservé ce créneau jusqu’à '.$creneau['fin']->format('H\hi'),
                immediat: true,
                actions: [$this->reporterADemain($creneau['tache'])],
                regler: $this->marquerFaite($creneau['tache']),
                discret: 'Votre prochaine tâche commence',
                echeance: $creneau['fin'],
                aUneHeure: true,
            );
        }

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

        yield from $this->echeancesProches();
    }

    /**
     * Ce qui arrive dans les dix jours, et l'urgent que personne n'a daté.
     *
     * @return iterable<PointAttention>
     */
    private function echeancesProches(): iterable
    {
        $enCreneau = $this->plan->creneaux()->filter(fn (array $c): bool => ! $c['debut']->isFuture() && ! $c['fin']->isPast())->pluck('tache.id');
        $proches = Tache::query()->ouvertes()
            ->whereBetween('echeance_at', [today(), today()->addDays(self::JOURS_D_AVANCE)->endOfDay()])
            // Plus c'est important, plus c'est annoncé tôt : dix jours, cinq, puis deux.
            ->where(fn ($q) => $q->where('priorite', '<=', Priorite::Haute->value)
                ->orWhere(fn ($q2) => $q2->where('priorite', Priorite::Normale->value)->where('echeance_at', '<=', today()->addDays(5)->endOfDay()))
                ->orWhere('echeance_at', '<=', today()->addDays(2)->endOfDay()))
            ->orderBy('echeance_at')->orderBy('priorite')->limit(30)->get()
            ->reject(fn (Tache $t): bool => $enCreneau->contains($t->id)
                || ($t->aUneHeure() && $t->echeance_at->between(now(), now()->addMinutes(self::MINUTES_AVANT))));

        foreach ($proches as $tache) {
            yield new PointAttention(
                cle: "tache-proche:{$tache->id}:{$tache->echeance_at->format('Ymd')}",
                titre: $tache->titre,
                lien: route('taches.show', $tache),
                detail: ucfirst($tache->quand()).($tache->interlocuteur ? ', avec '.$tache->interlocuteur : ''),
                haute: $tache->priorite === Priorite::Urgente,
                regler: $this->marquerFaite($tache),
                echeance: $tache->echeance_at,
                aUneHeure: $tache->aUneHeure(),
                aVenir: true,
            );
        }

        $sansDate = Tache::query()->ouvertes()->whereNull('echeance_at')->where('statut', '!=', StatutTache::EnAttente->value)
            ->whereIn('priorite', [Priorite::Urgente->value, Priorite::Haute->value])->parPriorite()->limit(10)->get();
        foreach ($sansDate as $tache) {
            yield new PointAttention(
                cle: "tache-sans-date:{$tache->id}",
                titre: $tache->titre,
                lien: route('taches.show', $tache),
                detail: 'Priorité '.mb_strtolower($tache->priorite->libelle()).', mais aucune date : pour quand ?',
                regler: $this->marquerFaite($tache),
                aVenir: true,
            );
        }
    }

    public function rappels(Carbon $jusqua): iterable
    {
        foreach ($this->alHeure(now()->addMinutes(self::MINUTES_AVANT), $jusqua->copy()->addMinutes(self::MINUTES_AVANT)) as $tache) {
            yield new RappelPrevu(
                $this->cleHeure($tache),
                $tache->echeance_at->copy()->subMinutes(self::MINUTES_AVANT),
                'À faire pour '.$tache->echeance_at->format('H\hi').' : '.$tache->titre,
                $tache->interlocuteur ? 'Avec '.$tache->interlocuteur : '',
                'Tâche à terminer pour '.$tache->echeance_at->format('H\hi'),
                route('taches.show', $tache),
            );
        }

        foreach ($this->plan->creneaux() as $creneau) {
            if ($creneau['debut']->isFuture()) {
                yield new RappelPrevu(
                    $this->cleCreneau($creneau),
                    $creneau['debut'],
                    'C’est le moment : '.$creneau['tache']->titre,
                    'Je vous ai réservé ce créneau jusqu’à '.$creneau['fin']->format('H\hi'),
                    'Votre prochaine tâche commence',
                    route('taches.show', $creneau['tache']),
                );
            }
        }
    }

    /**
     * @return Collection<int, Tache>
     */
    private function alHeure(Carbon $debut, Carbon $fin): Collection
    {
        return Tache::query()->ouvertes()->whereBetween('echeance_at', [$debut, $fin])->orderBy('echeance_at')->limit(30)->get()
            ->filter(fn (Tache $t): bool => $t->aUneHeure())->values();
    }

    private function cleHeure(Tache $tache): string
    {
        return "tache-heure:{$tache->id}:{$tache->echeance_at->format('YmdHi')}";
    }

    /**
     * @param  array{tache: Tache, debut: Carbon, fin: Carbon}  $creneau
     */
    private function cleCreneau(array $creneau): string
    {
        return "tache-plan:{$creneau['tache']->id}:{$creneau['debut']->format('YmdHi')}";
    }

    private function reporterADemain(Tache $tache): ActionProposee
    {
        $demain = ($tache->echeance_at ?? today()->setTime(9, 0))->copy()->setDateFrom(today()->addDay());

        return ActionProposee::parOutil('demain', 'Reporter à demain', 'mettre_a_jour_tache', ['id' => $tache->id, 'reporter_a' => $demain->toIso8601String()], 'report');
    }

    private function marquerFaite(Tache $tache): Closure
    {
        return ActionProposee::parOutil('faite', '', 'mettre_a_jour_tache', ['id' => $tache->id, 'statut' => StatutTache::Faite->value])->executer;
    }

    private function enRetard(Tache $tache): PointAttention
    {
        $actions = [$this->reporterADemain($tache)];
        if ($tache->reports >= 2) {
            $actions[] = ActionProposee::parOutil('abandonner', 'Abandonner', 'mettre_a_jour_tache', ['id' => $tache->id, 'statut' => StatutTache::Abandonnee->value], 'fermer');
        }

        return new PointAttention(
            cle: "tache:{$tache->id}:{$tache->echeance_at->format('Ymd')}",
            titre: $tache->titre,
            lien: route('taches.show', $tache),
            detail: 'En retard depuis le '.$tache->echeance_at->translatedFormat('j F')
                .($tache->reports >= 2 ? ", déjà reportée {$tache->reports} fois : à découper, à confier ou à abandonner" : ''),
            haute: in_array($tache->priorite, [Priorite::Urgente, Priorite::Haute], true),
            rappelDes: $tache->echeance_at->copy()->addDay()->startOfDay(),
            actions: $actions,
            regler: $this->marquerFaite($tache),
            echeance: $tache->echeance_at,
        );
    }

    private function sansNouvelles(Tache $tache): PointAttention
    {
        $jours = (int) $tache->updated_at->diffInDays(now());

        return new PointAttention(
            cle: "tache-attente:{$tache->id}:{$tache->updated_at->format('Ymd')}",
            titre: 'Sans nouvelles : '.$tache->titre,
            lien: route('taches.show', $tache),
            detail: 'En attente'.($tache->interlocuteur ? ' de '.$tache->interlocuteur : '')." depuis {$jours} jours",
            rappelDes: $tache->updated_at->copy()->addDays(self::JOURS_SANS_NOUVELLES),
            relanceHeures: 96,
            actions: [ActionProposee::parOutil('relancer', 'Prévoir la relance demain', 'mettre_a_jour_tache', ['id' => $tache->id, 'reporter_a' => today()->addDay()->setTime(9, 0)->toIso8601String()], 'report')],
            regler: $this->marquerFaite($tache),
        );
    }
}

<?php

namespace Modules\Reunions\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Agenda\Models\Evenement;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Models\Reunion;

/**
 * Réunions suivies par Donalde et rendez-vous passés d'une journée, avec ce qui
 * y a été décidé, pour les points du matin et du soir. Une réunion qui figure
 * aussi dans l'agenda n'est citée qu'une fois.
 */
class ReunionsDuJour
{
    private const DECISIONS_MAX = 3;

    private const RENDEZ_VOUS_MAX = 10;

    /** Écart toléré entre l'heure prévue dans l'agenda et le début de l'enregistrement. */
    private const ECART_MINUTES = 20;

    /**
     * @return list<string> vide s'il ne s'est rien passé
     */
    public function lignes(Carbon $jour): array
    {
        [$debut, $fin] = [$jour->copy()->startOfDay(), $jour->copy()->endOfDay()];
        $reunions = $this->reunions($debut, $fin);
        $rendezVous = $this->rendezVous($debut, $fin, $reunions);

        $lignes = [];
        foreach ($reunions->toBase()->concat($rendezVous->take(self::RENDEZ_VOUS_MAX))->sortBy('debut_at') as $element) {
            array_push($lignes, ...($element instanceof Reunion ? $this->reunion($element) : [$this->evenement($element)]));
        }
        if (($reste = $rendezVous->count() - self::RENDEZ_VOUS_MAX) > 0) {
            $lignes[] = "Et {$reste} autre(s) rendez-vous.";
        }

        return $lignes;
    }

    public function nombre(Carbon $jour): int
    {
        return count($this->tenues($jour->copy()->startOfDay(), $jour->copy()->endOfDay()));
    }

    /**
     * Réunions suivies et rendez-vous passés d'une période, chacun une fois.
     *
     * @return list<array{titre: string, le: string, decisions: list<string>, actions: int}>
     */
    public function tenues(Carbon $debut, Carbon $fin): array
    {
        $reunions = $this->reunions($debut, $fin);

        return $reunions->toBase()->concat($this->rendezVous($debut, $fin, $reunions))->sortBy('debut_at')
            ->map(fn (Reunion|Evenement $e): array => [
                'titre' => $e->titre, 'le' => $e->debut_at->toDateString(),
                'decisions' => $e instanceof Reunion ? array_values(array_filter((array) ($e->rapport['decisions'] ?? []), is_string(...))) : [],
                'actions' => $e instanceof Reunion ? count($e->actions()) : 0,
            ])->values()->all();
    }

    /**
     * @return Collection<int, Reunion>
     */
    private function reunions(Carbon $debut, Carbon $fin): Collection
    {
        return Reunion::query()->whereBetween('debut_at', [$debut, $fin])->orderBy('debut_at')->get();
    }

    /**
     * Rendez-vous terminés, sans les créneaux de travail réservés à une tâche.
     *
     * @param  Collection<int, Reunion>  $reunions
     * @return Collection<int, Evenement>
     */
    private function rendezVous(Carbon $debut, Carbon $fin, Collection $reunions): Collection
    {
        return Evenement::query()->rendezVous()->whereNull('tache_id')
            ->whereBetween('debut_at', [$debut, $fin])
            ->orderBy('debut_at')->get()
            ->filter(fn (Evenement $e): bool => ($e->toute_journee || $e->finEffective()->isPast())
                && ! $reunions->contains(fn (Reunion $r): bool => ! $e->toute_journee && $this->estLaMeme($e, $r)))
            ->values();
    }

    private function estLaMeme(Evenement $evenement, Reunion $reunion): bool
    {
        if (Str::lower(trim($evenement->titre)) === Str::lower(trim($reunion->titre))) {
            return $reunion->debut_at->lt($evenement->finEffective()) && ($reunion->fin_at ?? now())->gt($evenement->debut_at);
        }

        return abs($evenement->debut_at->diffInMinutes($reunion->debut_at)) <= self::ECART_MINUTES;
    }

    private function evenement(Evenement $evenement): string
    {
        return ($evenement->toute_journee ? 'Journée' : $evenement->debut_at->format('H\hi')).' · '.$evenement->titre;
    }

    /**
     * @return list<string>
     */
    private function reunion(Reunion $reunion): array
    {
        $entete = $reunion->debut_at->format('H\hi').' · '.$reunion->titre;
        if ($reunion->statut !== StatutReunion::Terminee) {
            return [$entete.' — '.match ($reunion->statut) {
                StatutReunion::EnCours => $reunion->debut_at->isToday() ? 'en cours' : 'jamais arrêtée : à terminer dans Réunions',
                default => $reunion->duree().', compte rendu pas encore rédigé',
            }];
        }

        $decisions = array_values(array_filter((array) ($reunion->rapport['decisions'] ?? []), fn (mixed $d): bool => is_string($d) && filled($d)));
        $lignes = [$entete.' — '.$reunion->duree().($decisions === [] ? ', aucune décision relevée' : '')];
        foreach (array_slice($decisions, 0, self::DECISIONS_MAX) as $decision) {
            $lignes[] = 'Décidé : '.Str::limit(Str::squish($decision), 160, '…');
        }
        if (($reste = count($decisions) - self::DECISIONS_MAX) > 0) {
            $lignes[] = "Et {$reste} autre(s) décision(s) dans le compte rendu.";
        }

        return $lignes;
    }
}

<?php

namespace Modules\Rituels\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\Courriel;
use Modules\Messages\Models\Envoi;
use Modules\PlanDeMatch\Models\Routine;
use Modules\Reunions\Services\ReunionsDuJour;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Mission;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\Travail;

/**
 * Ce qui a été fait et reporté dans une journée, tous modules confondus, d'après
 * ce qui est enregistré : rien n'est déduit ni estimé. Les courriels et messages
 * sont comptés, jamais cités : leurs noms et objets peuvent venir de tiers.
 */
class BilanDuJour
{
    private const TACHES_MAX = 12;

    /** Gestes du journal cités en une ligne, au singulier et au pluriel. */
    private const GESTES = [
        'tache.creee' => ['tâche créée', 'tâches créées'],
        'evenement.cree' => ['rendez-vous ajouté', 'rendez-vous ajoutés'],
        'evenement.modifie' => ['rendez-vous modifié', 'rendez-vous modifiés'],
        'evenement.supprime' => ['rendez-vous supprimé', 'rendez-vous supprimés'],
        'contact.cree' => ['contact ajouté', 'contacts ajoutés'],
        'tiers.cree' => ['fiche client ou fournisseur créée', 'fiches clients ou fournisseurs créées'],
        'tiers.echange_note' => ['échange client noté', 'échanges clients notés'],
        'mission.creee' => ['mission ajoutée', 'missions ajoutées'],
        'mouvement.valide' => ['mouvement validé', 'mouvements validés'],
        'paiement.paye' => ['paiement réglé', 'paiements réglés'],
        'projet.cree' => ['projet créé', 'projets créés'],
        'flow.action' => ['action dans une application Flow', 'actions dans les applications Flow'],
    ];

    public function __construct(private ReunionsDuJour $reunions) {}

    /**
     * @return list<string> vide si rien n'est enregistré ce jour-là
     */
    public function fait(Carbon $jour): array
    {
        $taches = $this->terminees($jour);
        $lignes = $taches->take(self::TACHES_MAX)->map(fn (Tache $t): string => $t->titre.' ['.$t->pole->court().']')->values()->all();
        if (($reste = $taches->count() - self::TACHES_MAX) > 0) {
            $lignes[] = "Et {$reste} autre(s) tâche(s) terminée(s).";
        }

        foreach ($this->missionsTraitees($jour) as $mission) {
            $lignes[] = 'Échéance traitée : '.$mission->tiers->nomAffiche().' — '.$mission->titre();
        }

        $periode = $this->periode($jour);
        $comptes = [
            self::accorder(Envoi::query()->whereBetween('envoye_le', $periode)->count(), 'message envoyé', 'messages envoyés'),
            self::accorder($this->courrielsTraites($jour), 'courriel traité', 'courriels traités'),
            self::accorder(Travail::query()->where('statut', StatutTravail::Termine)->whereBetween('fin_at', $periode)->count(), 'travail de fond terminé', 'travaux de fond terminés'),
            self::accorder($this->habitudesTenues($jour), 'habitude tenue', 'habitudes tenues'),
        ];
        if (($comptes = array_filter($comptes)) !== []) {
            $lignes[] = ucfirst(implode(', ', $comptes)).'.';
        }

        if (($gestes = $this->gestes($jour)) !== null) {
            $lignes[] = $gestes;
        }

        return $lignes;
    }

    /**
     * Tâches remises à un autre jour et toujours ouvertes.
     *
     * @return list<string>
     */
    public function reporte(Carbon $jour): array
    {
        return $this->reportees($jour)
            ->map(fn (Tache $t): string => $t->titre.' ['.$t->pole->court().'] — au '.$t->echeance_at->translatedFormat('l j F'))
            ->values()->all();
    }

    /**
     * Le point en une ou deux phrases : c'est ce qui s'affiche sur le téléphone.
     */
    public function phrase(string $type, Carbon $jour): string
    {
        $veille = $jour->copy()->subDay();
        $ouvertes = Tache::query()->duJour($jour)->get();
        $retards = $ouvertes->filter->estEnRetard()->count();
        $resteOuvert = self::accorder($ouvertes->count(), 'tâche', 'tâches').($retards > 0 ? ' dont '.$retards.' en retard' : '');

        if ($type === 'briefing') {
            $hier = $this->resumeFait($veille);
            $aujourdhui = array_filter([
                self::accorder($this->rendezVousPrevus($jour), 'rendez-vous', 'rendez-vous'),
                $ouvertes->isEmpty() ? '' : $resteOuvert,
            ]);

            return ($hier === '' ? '' : "Hier : {$hier}. ")
                .($aujourdhui === [] ? 'Aujourd’hui : rien de prévu, avancez un projet important.' : 'Aujourd’hui : '.implode(' et ', $aujourdhui).'.');
        }

        $fait = $this->resumeFait($jour);
        $reportees = $this->reportees($jour)->count();

        return ($fait === '' ? 'Rien n’est noté comme fait aujourd’hui. ' : "Aujourd’hui : {$fait}. ")
            .($ouvertes->isEmpty() ? 'Aucune tâche du jour ne reste ouverte.' : "Reste ouvert : {$resteOuvert}.")
            .($reportees > 0 ? ' Reporté : '.self::accorder($reportees, 'tâche', 'tâches').'.' : '');
    }

    private function resumeFait(Carbon $jour): string
    {
        return implode(' et ', array_filter([
            self::accorder($this->terminees($jour)->count(), 'tâche terminée', 'tâches terminées'),
            self::accorder($this->reunions->nombre($jour), 'réunion ou rendez-vous', 'réunions ou rendez-vous'),
        ]));
    }

    private function rendezVousPrevus(Carbon $jour): int
    {
        return Evenement::query()->rendezVous()->entre($jour->copy()->startOfDay(), $jour->copy()->endOfDay())->count();
    }

    /**
     * @return Collection<int, Tache>
     */
    private function terminees(Carbon $jour): Collection
    {
        return Tache::query()->where('statut', StatutTache::Faite)->whereBetween('terminee_at', $this->periode($jour))->orderBy('priorite')->orderBy('terminee_at')->get();
    }

    /**
     * Un report se fait à l'écran, sur le téléphone ou en le demandant à Donalde.
     *
     * @return Collection<int, Tache>
     */
    private function reportees(Carbon $jour): Collection
    {
        $ids = AuditLog::query()->depuisRemiseANeuf()->whereIn('action', ['tache.reportee', 'tache.modifiee'])
            ->whereBetween('created_at', $this->periode($jour))->get()
            ->filter(fn (AuditLog $a): bool => $a->action === 'tache.reportee' || filled($a->details['reporter_a'] ?? null))
            ->pluck('cible_id')->unique();

        return Tache::query()->ouvertes()->whereKey($ids->all())->where('echeance_at', '>', $jour->copy()->endOfDay())->orderBy('echeance_at')->get();
    }

    /**
     * @return Collection<int, Mission>
     */
    private function missionsTraitees(Carbon $jour): Collection
    {
        $ids = AuditLog::query()->depuisRemiseANeuf()->where('action', 'mission.echeance_traitee')->whereBetween('created_at', $this->periode($jour))->pluck('cible_id')->unique();

        return Mission::query()->with('tiers:id,raison_sociale,sigle')->whereKey($ids->all())->get();
    }

    private function courrielsTraites(Carbon $jour): int
    {
        return Courriel::query()->where(fn (Builder $q) => $q->whereBetween('traite_le', $this->periode($jour))->orWhereBetween('repondu_le', $this->periode($jour)))->count();
    }

    private function habitudesTenues(Carbon $jour): int
    {
        return Routine::query()->whereHas('pointages', fn (Builder $q) => $q->where('jour', $jour->toDateString())->where('fait', true))->count();
    }

    private function gestes(Carbon $jour): ?string
    {
        $entrees = AuditLog::query()->depuisRemiseANeuf()->whereIn('action', array_keys(self::GESTES))->whereBetween('created_at', $this->periode($jour))->get(['id', 'action', 'acteur']);
        if ($entrees->isEmpty()) {
            return null;
        }

        $nombres = $entrees->countBy('action');
        $gestes = [];
        foreach (self::GESTES as $action => [$un, $plusieurs]) {
            $gestes[] = self::accorder($nombres->get($action, 0), $un, $plusieurs);
        }
        $parDonalde = $entrees->where('acteur', 'donalde')->count();
        $auteur = match ($parDonalde) {
            0 => '',
            $entrees->count() => ', par Donalde',
            default => ", dont {$parDonalde} par Donalde",
        };

        return 'Dans l’application : '.implode(', ', array_filter($gestes)).$auteur.'.';
    }

    /**
     * @return array{Carbon, Carbon}
     */
    private function periode(Carbon $jour): array
    {
        return [$jour->copy()->startOfDay(), $jour->copy()->endOfDay()];
    }

    private static function accorder(int $nombre, string $un, string $plusieurs): string
    {
        return $nombre === 0 ? '' : $nombre.' '.($nombre === 1 ? $un : $plusieurs);
    }
}

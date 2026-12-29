<?php

namespace Modules\Integrations\Services;

use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Models\RapportEquipe;
use Throwable;

/**
 * Contrôle du travail de l'équipe : relève les tâches de TASKFLOW et les pointages,
 * tient à jour la photo de la semaine et envoie le rapport hebdomadaire au
 * propriétaire. Les pages et rappels lisent la photo, jamais TASKFLOW en direct.
 *
 * @phpstan-type TacheResumee array{id: int, titre: string, client: ?string, statut: string, echeance: ?string, terminee_le: ?string, jours_retard: int}
 */
class SuiviEquipe
{
    private const CLE_PANNE = 'equipe.panne';

    public function __construct(private TaskFlow $taskFlow, private PointagesFlow $pointages) {}

    public function estConfigure(): bool
    {
        return $this->taskFlow->estConfigure();
    }

    /** Une relance passe par la messagerie de TASKFLOW, fermée en lecture seule. */
    public function peutRelancer(): bool
    {
        return $this->estConfigure() && ! $this->taskFlow->lectureSeule();
    }

    /**
     * Relève la semaine en cours. Une panne de TASKFLOW laisse la dernière photo
     * intacte et remonte à l'appelant.
     */
    public function relever(): RapportEquipe
    {
        $lundi = now()->startOfWeek();

        try {
            $donnees = $this->composer($lundi);
        } catch (Throwable $exception) {
            Cache::forever(self::CLE_PANNE, [
                'depuis' => $this->panne()['depuis'] ?? now()->toIso8601String(),
                'raison' => $this->raison($exception),
            ]);

            throw $exception;
        }

        Cache::forget(self::CLE_PANNE);

        return RapportEquipe::query()->updateOrCreate(
            ['semaine_du' => $lundi->toDateString()],
            ['donnees' => $donnees, 'releve_le' => now()],
        );
    }

    /**
     * @return array{depuis: string, raison: string}|null
     */
    public function panne(): ?array
    {
        return Cache::get(self::CLE_PANNE);
    }

    public function semaine(?Carbon $jour = null): ?RapportEquipe
    {
        return RapportEquipe::query()->where('semaine_du', ($jour ?? now())->copy()->startOfWeek()->toDateString())->first();
    }

    /**
     * Le rapport part une seule fois par semaine, au jour et à l'heure réglés ou,
     * si TASKFLOW était en panne, à la première relève réussie ensuite.
     */
    public function envoyerSiDu(RapportEquipe $rapport): bool
    {
        if (! Setting::actif('equipe.rapport_actif') || $rapport->envoye_le !== null || now()->lt($this->momentEnvoi($rapport->semaine_du))) {
            return false;
        }

        $proprietaire = User::query()->where('role', Role::Proprietaire)->where('actif', true)->first();
        if ($proprietaire === null) {
            return false;
        }

        // Noté avant l'envoi : un échec de messagerie ne fait pas repartir le rapport en boucle.
        $rapport->update(['envoye_le' => now()]);
        $totaux = $rapport->donnees['totaux'];

        // Aucun nom dans la notification : le détail reste dans l'application.
        $lignes = [
            "{$totaux['terminees']} tâche(s) terminée(s), dont {$totaux['terminees_en_retard']} après l’échéance",
            "{$totaux['en_retard']} en retard, {$totaux['ouvertes']} ouverte(s) en tout",
            "{$totaux['a_valider']} en attente de validation",
        ];
        if (($rapport->donnees['pointages']['etat'] ?? '') === 'ok') {
            $lignes[] = "{$totaux['retards_pointage']} arrivée(s) en retard, {$totaux['absences']} absence(s) non justifiée(s)";
        }

        $proprietaire->notify(new RappelAutonomeNotification(
            'Rapport de la semaine : équipe',
            implode("\n", $lignes),
            'equipe',
            route('integrations.equipe', ['semaine' => $rapport->semaine_du->toDateString()]),
            cle: 'equipe:rapport:'.$rapport->semaine_du->toDateString(),
            discret: 'Le rapport de la semaine est prêt',
        ));
        AuditLog::noter('equipe.rapport_envoye', $rapport);

        return true;
    }

    /**
     * Relance un collaborateur sur ses tâches en retard, dans la messagerie de
     * TASKFLOW, une fois par jour au plus. Ne part que sur l'ordre du propriétaire :
     * c'est à l'appelant de le vérifier.
     *
     * @return array{ok: bool, resume?: string, message?: string}
     */
    public function relancer(int $employeId): array
    {
        if (! $this->peutRelancer()) {
            return ['ok' => false, 'message' => $this->estConfigure() ? TaskFlow::MESSAGE_LECTURE_SEULE : 'TaskFlow : configuration pas terminée.'];
        }

        $employe = collect($this->semaine()?->donnees['employes'] ?? [])->firstWhere('id', $employeId);
        if ($employe === null || $employe['en_retard'] === []) {
            return ['ok' => false, 'message' => 'Aucune tâche en retard connue pour cette personne.'];
        }

        // On ne s'envoie pas de relance à soi-même : les messages partent de ce compte.
        if ($employe['soi'] ?? false) {
            return ['ok' => false, 'message' => 'Ce sont vos propres tâches : Donalde vous les rappelle ici, sans message dans TASKFLOW.'];
        }

        $cle = "equipe.relance.{$employeId}";
        if (! Cache::add($cle, now()->toIso8601String(), now()->addDay())) {
            return ['ok' => false, 'message' => "{$employe['nom']} a déjà été relancé(e) il y a moins de 24 heures."];
        }

        try {
            $this->taskFlow->ecrireA($employeId, $this->texteRelance($employe));
        } catch (Throwable $exception) {
            report($exception);
            // Refus net de TASKFLOW : rien n'est parti, une nouvelle tentative est permise.
            if ($exception instanceof RequestException && $exception->response->clientError()) {
                Cache::forget($cle);

                return ['ok' => false, 'message' => 'TASKFLOW a refusé le message : rien n’est parti.'];
            }

            // Coupure ou erreur en route : le message est peut-être parti, on ne le répète pas.

            return ['ok' => false, 'message' => 'TASKFLOW n’a pas répondu : vérifiez dans sa messagerie avant de relancer.'];
        }

        AuditLog::noter('equipe.relance', details: ['employe' => $employeId, 'taches' => count($employe['en_retard'])]);

        return ['ok' => true, 'resume' => "Relance envoyée à {$employe['nom']} dans TASKFLOW."];
    }

    /**
     * @param  array<string, mixed>  $employe
     */
    public function texteRelance(array $employe): string
    {
        $taches = collect($employe['en_retard']);
        $lignes = $taches->take(10)->map(fn (array $t): string => '- '.$t['titre'].($t['client'] ? " ({$t['client']})" : '').', échéance le '.Carbon::parse($t['echeance'])->format('d/m/Y'));
        if ($taches->count() > 10) {
            $lignes->push('- et '.($taches->count() - 10).' autre(s)');
        }
        $debut = $taches->count() === 1 ? 'Cette tâche a dépassé son échéance' : 'Ces tâches ont dépassé leur échéance';

        return "Bonjour,\n\n{$debut} :\n{$lignes->join("\n")}\n\nMerci de mettre leur statut à jour dans TaskFlow et d’indiquer la date à laquelle vous pensez terminer, ou ce qui vous bloque.\n\nDonalde, assistante de la direction";
    }

    private function momentEnvoi(Carbon $lundi): Carbon
    {
        $jour = min(7, max(1, (int) ReglagesController::valeur('equipe.rapport_jour')));
        [$heure, $minute] = array_pad(array_map(intval(...), explode(':', ReglagesController::valeur('equipe.rapport_heure'))), 2, 0);

        return $lundi->copy()->startOfWeek()->addDays($jour - 1)->setTime($heure, $minute);
    }

    /**
     * @return array<string, mixed>
     */
    private function composer(Carbon $lundi): array
    {
        $du = $lundi->toDateString();
        $au = $lundi->copy()->endOfWeek()->toDateString();

        ['taches' => $taches, 'complet' => $complet] = $this->taskFlow->tachesDeLaPeriode($du, $au);
        $personnes = collect($this->taskFlow->employes())->keyBy('id');

        // Une tâche peut être confiée à quelqu'un qui n'est plus dans la liste des employés.
        foreach ($taches as $tache) {
            foreach ($tache['responsables'] as $responsable) {
                if (! $personnes->has($responsable['id'])) {
                    $personnes->put($responsable['id'], [...$responsable, 'email' => null, 'service' => null, 'actif' => false, 'soi' => false]);
                }
            }
        }

        ['etat' => $etat, 'lignes' => $presences] = $this->lirePointages();
        [$parEmploye, $nonRapproches] = $this->rapprocher($personnes, $presences);

        $taches = collect($taches)->map(fn (array $t): array => $this->qualifier($t, $du, $au));

        $employes = $personnes->map(function (array $personne) use ($taches, $parEmploye): array {
            $siennes = $taches->filter(fn (array $t): bool => in_array($personne['id'], array_column($t['responsables'], 'id'), true));

            return [
                'id' => $personne['id'],
                'nom' => $personne['nom'],
                'service' => $personne['service'],
                'actif' => $personne['actif'],
                'soi' => $personne['soi'],
                'terminees' => $this->resumer($siennes->where('etat', 'terminee')->sortBy('terminee_le')),
                'en_retard' => $this->resumer($siennes->where('depassee', true)->sortBy('echeance')),
                'a_valider' => $this->resumer($siennes->where('etat', 'a_valider')->where('depassee', false)),
                'en_cours' => $this->resumer($siennes->where('etat', 'en_cours')->where('depassee', false)->sortBy(fn (array $t): string => $t['echeance'] ?? '9999')),
                'presence' => $parEmploye[$personne['id']] ?? null,
            ];
        })
            // Un ancien collaborateur sans tâche ni pointage n'a rien à faire dans le rapport.
            ->filter(fn (array $e): bool => $e['actif'] || $e['presence'] !== null || $e['terminees'] !== [] || $e['en_retard'] !== [] || $e['a_valider'] !== [] || $e['en_cours'] !== [])
            ->sortBy([fn (array $a, array $b): int => count($b['en_retard']) <=> count($a['en_retard']), fn (array $a, array $b): int => strcasecmp($a['nom'], $b['nom'])])
            ->values();

        $ouvertes = $taches->whereIn('etat', ['en_cours', 'a_valider']);
        $terminees = $taches->where('etat', 'terminee');

        return [
            'du' => $du,
            'au' => $au,
            'complet' => $complet,
            // Chaque tâche compte une fois ici, même confiée à plusieurs personnes.
            'totaux' => [
                'terminees' => $terminees->count(),
                'terminees_en_retard' => $terminees->where('jours_retard', '>', 0)->count(),
                'ouvertes' => $ouvertes->count(),
                'en_retard' => $ouvertes->where('depassee', true)->count(),
                'a_valider' => $ouvertes->where('etat', 'a_valider')->count(),
                'sans_echeance' => $ouvertes->whereNull('echeance')->count(),
                'retards_pointage' => (int) array_sum(array_column($presences, 'retards')),
                'absences' => (int) array_sum(array_column($presences, 'absences')),
            ],
            'employes' => $employes->all(),
            'sans_responsable' => $this->resumer($ouvertes->filter(fn (array $t): bool => $t['responsables'] === [])),
            'pointages' => ['etat' => $etat, 'non_rapproches' => $nonRapproches],
        ];
    }

    /**
     * Le rapport des tâches part même si les pointages manquent ; il le dit.
     *
     * @return array{etat: string, lignes: list<array<string, mixed>>}
     */
    private function lirePointages(): array
    {
        if (! $this->pointages->estConfigure()) {
            return ['etat' => 'non_connecte', 'lignes' => []];
        }

        try {
            return ['etat' => 'ok', 'lignes' => $this->pointages->semaine(today()->toDateString())];
        } catch (Throwable $exception) {
            report($exception);

            return ['etat' => 'en_panne', 'lignes' => []];
        }
    }

    /**
     * Rattache chaque pointage à un employé de TASKFLOW : par adresse e-mail, sinon
     * par nom complet. Deux homonymes ne sont jamais départagés au hasard.
     *
     * @param  Collection<int, array<string, mixed>>  $personnes
     * @param  list<array<string, mixed>>  $presences
     * @return array{0: array<int, array<string, mixed>>, 1: list<string>}
     */
    private function rapprocher(Collection $personnes, array $presences): array
    {
        $parEmail = $personnes->filter(fn (array $p): bool => filled($p['email']))->groupBy(fn (array $p): string => mb_strtolower(trim($p['email'])));
        $parNom = $personnes->groupBy(fn (array $p): string => $this->cleNom($p['nom']));

        $rapproches = [];
        $restants = [];
        foreach ($presences as $presence) {
            $trouves = $parEmail->get(mb_strtolower(trim((string) $presence['email']))) ?? $parNom->get($this->cleNom($presence['nom']));
            $id = $trouves?->count() === 1 ? $trouves->first()['id'] : null;

            if ($id === null || isset($rapproches[$id])) {
                $restants[] = $presence['nom'];

                continue;
            }
            unset($presence['nom'], $presence['email']);
            $rapproches[$id] = $presence;
        }

        return [$rapproches, $restants];
    }

    /** « KOUASSI Awa » et « Awa Kouassi » désignent la même personne. */
    private function cleNom(string $nom): string
    {
        $mots = preg_split('/[^a-z0-9]+/', mb_strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom)), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        sort($mots);

        return implode(' ', $mots);
    }

    /**
     * @param  array<string, mixed>  $tache
     * @return array<string, mixed>
     */
    private function qualifier(array $tache, string $du, string $au): array
    {
        $terminee = $tache['statut'] === 'done';
        $reference = $terminee ? $tache['terminee_le'] : today()->toDateString();
        $retard = $tache['echeance'] !== null && $reference !== null && $tache['echeance'] < $reference
            ? (int) Carbon::parse($tache['echeance'])->diffInDays(Carbon::parse($reference))
            : 0;

        return [
            ...$tache,
            'etat' => match (true) {
                $terminee && $tache['terminee_le'] !== null && $tache['terminee_le'] >= $du && $tache['terminee_le'] <= $au => 'terminee',
                $terminee => 'hors_periode',
                $tache['statut'] === 'review' => 'a_valider',
                default => 'en_cours',
            },
            'jours_retard' => $retard,
            'depassee' => ! $terminee && $retard > 0,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $taches
     * @return list<TacheResumee>
     */
    private function resumer(Collection $taches): array
    {
        return array_values($taches->map(fn (array $t): array => [
            'id' => $t['id'],
            'titre' => $t['titre'],
            'client' => $t['client'] ?? $t['projet'],
            'statut' => $t['statut_libelle'] ?? $t['statut'],
            'echeance' => $t['echeance'],
            'terminee_le' => $t['terminee_le'],
            'jours_retard' => $t['jours_retard'],
        ])->all());
    }

    private function raison(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof LiaisonFlowImpossible => $exception->getMessage(),
            $exception instanceof RequestException && in_array($exception->response->status(), [401, 403], true) => 'l’accès est refusé (jeton expiré, ou compte relié inadapté)',
            $exception instanceof RequestException => "réponse {$exception->response->status()} de l’application",
            default => 'l’application est injoignable',
        };
    }
}

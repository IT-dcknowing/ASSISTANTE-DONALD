<?php

namespace Modules\Integrations\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Core\Enums\Pole;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Models\TacheTaskFlow;
use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Throwable;

/**
 * Tient chaque tâche du cabinet à la fois dans Donalde et dans TASKFLOW.
 *
 * - Seul un geste du propriétaire (écran, téléphone, ordre écrit dans la
 *   discussion) part dans TASKFLOW : jamais un rituel, un agent de fond ou un
 *   contenu reçu.
 * - Ce qui est privé (famille, santé, couple…) reste dans Donalde, sauf demande
 *   expresse.
 * - Tant que TASKFLOW n'est pas relié, tout attend ici et part ensuite, une fois.
 *
 * Les tâches sont suivies par leurs événements ; l'envoi se fait tout de suite
 * dans la discussion, sinon par la commande donalde:taches-taskflow, chaque minute.
 */
class TachesDesDeuxCotes implements MiroirTaches
{
    use ChercheCollaborateur;

    /** Au-delà, une disparition groupée ressemble à une panne de TASKFLOW. */
    private const DISPARITIONS_MAX = 5;

    private const LECTURES_MAX = 20;

    /** Vrai pendant qu'une valeur venue de TASKFLOW est écrite dans Donalde. */
    private bool $enLecture = false;

    /** @var list<array{id: int, nom: string, email: ?string, service: ?string, actif: bool, soi: bool}>|null */
    private ?array $employes = null;

    public function __construct(private ContexteOutils $contexte) {}

    // ----- Suivi des tâches de Donalde -----

    public function noterCreation(Tache $tache): void
    {
        if ($this->enLecture || ! $this->autorise() || ! $this->estDuCabinet($tache)) {
            return;
        }

        TacheTaskFlow::query()->create([
            'tache_id' => $tache->id,
            'etat' => TacheTaskFlow::A_ENVOYER,
            // Laisse à la discussion le temps de dire à qui elle est confiée.
            'prochain_essai_at' => $this->contexte->messageUtilisateurId() !== null ? now()->addMinutes(2) : null,
        ]);
    }

    public function noterModification(Tache $tache): void
    {
        if ($this->enLecture || ! $this->autorise() || ! $tache->wasChanged(['titre', 'description', 'pole', 'priorite', 'statut', 'echeance_at'])) {
            return;
        }

        $lien = $this->lien($tache);
        if ($lien === null) {
            if ($tache->statut->estOuverte()) {
                $this->noterCreation($tache);
            }

            return;
        }
        if ($lien->etat === TacheTaskFlow::EXCLUE) {
            return;
        }

        if ($tache->statut === StatutTache::Abandonnee || (! $this->estDuCabinet($tache) && ! $lien->expresse)) {
            $this->aRetirer($lien);
        } elseif ($lien->etat !== TacheTaskFlow::DISPARUE) {
            $this->aEnvoyer($lien);
        }
    }

    public function noterSuppression(Tache $tache): void
    {
        $lien = $this->lien($tache);
        // Une suppression définitive emporte le lien : TASKFLOW n'est alors pas touché.
        if ($lien !== null && ! $this->enLecture && ! $tache->isForceDeleting() && $this->autorise()) {
            $this->aRetirer($lien);
        }
    }

    public function noterRestauration(Tache $tache): void
    {
        if ($this->enLecture || ! $this->autorise()) {
            return;
        }

        $lien = $this->lien($tache);
        $lien === null ? $this->noterCreation($tache) : ($lien->etat === TacheTaskFlow::EXCLUE ?: $this->aEnvoyer($lien));
    }

    // ----- Contrat des tâches -----

    public function verifier(array $noms): array
    {
        if ($noms === [] || ! $this->peutEcrire()) {
            return ['ok' => true];
        }

        try {
            $this->reconnaitre($noms);
        } catch (NomInconnu $exception) {
            return ['ok' => false, 'erreur' => $exception->getMessage(), 'collaborateurs' => $exception->proposes];
        } catch (Throwable $exception) {
            // TASKFLOW ne répond pas : les noms seront contrôlés à l'envoi.
            report($exception);
        }

        return ['ok' => true];
    }

    public function confier(Tache $tache, ?array $noms = null, ?bool $copier = null): void
    {
        if (! $this->autorise()) {
            return;
        }

        $lien = $this->lien($tache);

        if ($copier === false) {
            // Déjà partie : elle est aussi retirée de TASKFLOW.
            $lien !== null && ($lien->taskflow_id !== null || $lien->tentee_at !== null)
                ? $this->aRetirer($lien)
                : TacheTaskFlow::query()->updateOrCreate(['tache_id' => $tache->id], ['etat' => TacheTaskFlow::EXCLUE, 'expresse' => false]);

            return;
        }

        $expresse = $copier === true && $this->contexte->ordreDuProprietaire()?->citeTaskFlow() === true;
        if ($lien === null && ! $this->estDuCabinet($tache) && ! $expresse) {
            return;
        }

        $lien ??= new TacheTaskFlow(['tache_id' => $tache->id, 'etat' => TacheTaskFlow::A_ENVOYER]);
        if ($expresse) {
            $lien->expresse = true;
        }
        if ($noms !== null) {
            $lien->noms = $noms;
        }
        $voulue = $copier === true && ($expresse || $this->estDuCabinet($tache)) && $lien->etat !== TacheTaskFlow::LIEE;
        if ($lien->isDirty() || ! $lien->exists || $voulue) {
            $this->aEnvoyer($lien);
        }
    }

    public function envoyer(Tache $tache): ?string
    {
        $lien = $this->lien($tache);
        if ($lien !== null && in_array($lien->etat, [TacheTaskFlow::A_ENVOYER, TacheTaskFlow::A_RETIRER], true) && $this->peutEcrire()) {
            $this->synchroniser($lien);
        }

        $lien = $this->lien($tache);

        return $lien === null ? null : ($this->phrase($lien) ?: null);
    }

    public function etat(Tache $tache): ?array
    {
        $lien = $this->lien($tache);
        $phrase = $lien === null ? '' : $this->phrase($lien);
        if ($phrase === '') {
            return null;
        }

        $adresse = rtrim((string) (config('integrations.ponts.taskflow.adresse') ?: config('integrations.applications.taskflow.url')), '/');

        return [
            'phrase' => $phrase,
            'relie' => $lien->etat === TacheTaskFlow::LIEE,
            'responsables' => $lien->noms !== null && $lien->etat !== TacheTaskFlow::LIEE ? $lien->noms : array_column($lien->responsables ?? [], 'nom'),
            'lien' => $lien->taskflow_id !== null && in_array($lien->etat, [TacheTaskFlow::LIEE, TacheTaskFlow::A_ENVOYER], true) && str_starts_with($adresse, 'https://')
                ? "{$adresse}/account/tasks/{$lien->taskflow_id}" : null,
        ];
    }

    // ----- Échanges -----

    /** Vrai quand Donalde peut écrire dans TASKFLOW depuis le programme en cours. */
    public function peutEcrire(): bool
    {
        return $this->taskFlow()->estConfigure() && ! $this->taskFlow()->lectureSeule() && $this->taskFlow()->joignableIci();
    }

    /**
     * Envoie ce qui attend. S'arrête à la première panne : le reste attend aussi.
     *
     * @return int Tâches traitées
     */
    public function envoyerEnAttente(int $maximum = 20): int
    {
        if (! $this->peutEcrire()) {
            return 0;
        }

        $liens = TacheTaskFlow::query()
            ->whereIn('etat', [TacheTaskFlow::A_ENVOYER, TacheTaskFlow::A_RETIRER])
            ->where(fn ($r) => $r->whereNull('prochain_essai_at')->orWhere('prochain_essai_at', '<=', now()))
            ->with('tache')->orderBy('id')->limit($maximum)->get();

        $faites = 0;
        foreach ($liens as $lien) {
            if (! $this->synchroniser($lien)) {
                break;
            }
            $faites++;
        }

        return $faites;
    }

    /**
     * Reporte dans Donalde ce qui a changé dans TASKFLOW sur les tâches liées.
     *
     * @return int Tâches changées
     */
    public function recevoir(): int
    {
        $liens = TacheTaskFlow::query()->where('etat', TacheTaskFlow::LIEE)
            ->whereHas('tache', fn ($r) => $r->withoutTrashed()->where(fn ($q) => $q->ouvertes()->orWhere('terminee_at', '>=', now()->subWeek())))
            ->with('tache')->orderBy('id')->get();
        if ($liens->isEmpty()) {
            return 0;
        }

        $vues = array_column($this->taskFlow()->tachesDeLaPeriode(today()->subWeek()->toDateString(), today()->toDateString())['taches'], null, 'id');

        $changees = 0;
        $lues = 0;
        $disparues = [];
        foreach ($liens as $lien) {
            $la_bas = $vues[$lien->taskflow_id] ?? null;
            if ($la_bas === null && $lues++ < self::LECTURES_MAX) {
                try {
                    $la_bas = $this->taskFlow()->lire($lien->taskflow_id);
                } catch (RequestException $exception) {
                    throw_unless($exception->response->notFound(), $exception);
                    $disparues[] = $lien;
                }
            }
            if ($la_bas === null) {
                continue;
            }

            $nouveau = $this->valeurs($la_bas);
            $responsables = $this->responsables($la_bas);
            $champs = $this->appliquer($lien, $nouveau);
            if ($champs !== [] || $responsables !== ($lien->responsables ?? [])) {
                $this->accorder($lien, $lien->tache, $nouveau, ['responsables' => $responsables]);
                $changees++;
            }
        }

        if (count($disparues) > self::DISPARITIONS_MAX) {
            throw new LiaisonFlowImpossible(count($disparues).' tâches liées ne se trouvent plus dans TASKFLOW : rien n’a été changé dans Donalde');
        }
        foreach ($disparues as $lien) {
            $lien->update(['etat' => TacheTaskFlow::DISPARUE]);
        }

        return $changees + count($disparues);
    }

    /**
     * Une tâche vient d'être modifiée par son numéro TASKFLOW : Donalde suit si elle y est liée.
     *
     * @param  array<string, mixed>  $fiche
     */
    public function modifieeLaBas(int $taskflowId, array $fiche): bool
    {
        $lien = TacheTaskFlow::query()->where('taskflow_id', $taskflowId)->where('etat', TacheTaskFlow::LIEE)->first();
        if ($lien?->tache === null || $lien->tache->trashed()) {
            return false;
        }

        $nouveau = $this->valeurs($fiche, $lien->reference['la_bas'] ?? []);
        $this->appliquer($lien, $nouveau);
        $this->accorder($lien, $lien->tache, $nouveau);

        return true;
    }

    /** Même chose pour une tâche retirée de TASKFLOW : récupérable avec restaurer_tache. */
    public function retireeLaBas(int $taskflowId): bool
    {
        $lien = TacheTaskFlow::query()->where('taskflow_id', $taskflowId)->first();
        if ($lien === null) {
            return false;
        }

        $this->pendantLecture(fn (): ?bool => $lien->tache?->delete());
        $lien->update(['etat' => TacheTaskFlow::RETIREE, 'taskflow_id' => null, 'reference' => null, 'erreur' => null]);

        return true;
    }

    /** La copie de TASKFLOW n'existe plus, et c'est voulu : la tâche reste dans Donalde. */
    public function garderIci(TacheTaskFlow $lien): void
    {
        $lien->update(['etat' => TacheTaskFlow::EXCLUE, 'taskflow_id' => null, 'erreur' => null]);
    }

    public function renvoyer(TacheTaskFlow $lien): void
    {
        $lien->fill(['taskflow_id' => $lien->etat === TacheTaskFlow::DISPARUE ? null : $lien->taskflow_id]);
        $this->aEnvoyer($lien);
    }

    /**
     * @return bool Faux si TASKFLOW est en panne : inutile de continuer
     */
    private function synchroniser(TacheTaskFlow $lien): bool
    {
        // Un seul envoi à la fois par tâche : la discussion et la commande ne se doublent pas.
        $verrou = Cache::lock("taskflow.tache.{$lien->tache_id}", 180);
        if (! $verrou->get()) {
            return true;
        }

        try {
            $lien->refresh();
            match ($lien->etat) {
                TacheTaskFlow::A_ENVOYER => $lien->taskflow_id === null ? $this->creerLaBas($lien) : $this->modifierLaBas($lien),
                TacheTaskFlow::A_RETIRER => $this->retirerLaBas($lien),
                default => null,
            };

            return true;
        } catch (NomInconnu $exception) {
            $lien->update(['etat' => TacheTaskFlow::REFUSEE, 'erreur' => Str::limit($exception->getMessage(), 250), 'tentee_at' => null]);

            return true;
        } catch (Throwable $exception) {
            report($exception);
            $code = $exception instanceof RequestException ? $exception->response->status() : 0;

            if ($code >= 400 && $code < 500 && ! in_array($code, [401, 403, 408, 429], true)) {
                $lien->update(['etat' => TacheTaskFlow::REFUSEE, 'erreur' => 'TaskFlow a refusé cette tâche', 'tentee_at' => null]);

                return true;
            }

            $lien->update([
                'essais' => min(1000, $lien->essais + 1),
                'prochain_essai_at' => now()->addMinutes(min(60, 2 * ($lien->essais + 1))),
                // Refus d'accès : rien n'a été créé. Sinon, on ne sait pas, et on cherchera avant de recréer.
                ...(in_array($code, [401, 403], true) ? ['tentee_at' => null] : []),
            ]);

            return false;
        } finally {
            $verrou->release();
        }
    }

    private function creerLaBas(TacheTaskFlow $lien): void
    {
        $tache = $lien->tache;
        if ($tache === null || $tache->trashed()) {
            $this->retirerLaBas($lien);

            return;
        }

        $responsables = $this->pourQui($lien, $tache);
        $fiche = $lien->tentee_at === null ? null : $this->dejaCreee($lien, $tache);

        if ($fiche === null) {
            $lien->update(['tentee_at' => now()]);
            $reponse = $this->taskFlow()->creerTache(array_filter([
                ...$this->pourTaskFlow($tache),
                'description' => $tache->description === null ? null : Str::limit($tache->description, 9000),
                'assignee_ids' => array_column($responsables, 'id'),
            ], fn (mixed $v): bool => filled($v)));
            $fiche = $this->valeurs($reponse);
            throw_if($fiche['id'] < 1, LiaisonFlowImpossible::class, 'TASKFLOW n’a pas confirmé la création');
        }

        $this->accorder($lien, $tache, $fiche, ['responsables' => $responsables]);
        AuditLog::noter('taskflow.tache_liee', $tache, ['taskflow' => $lien->taskflow_id], 'donalde');
    }

    /**
     * Sans nom donné, la tâche est à Constant ; une action de réunion va à celui qui l'a prise.
     *
     * @return list<array{id: int, nom: string}>
     */
    private function pourQui(TacheTaskFlow $lien, Tache $tache): array
    {
        if ($lien->noms === null && $tache->source === 'reunion' && filled($tache->interlocuteur)) {
            try {
                return $this->reconnaitre([$tache->interlocuteur]);
            } catch (NomInconnu) {
                // Quelqu'un d'extérieur au cabinet : le suivi reste au compte relié.
            }
        }

        // Remise dans TASKFLOW : elle retrouve ceux à qui elle était confiée.
        return $this->reconnaitre($lien->noms ?? (array_column($lien->responsables ?? [], 'nom') ?: ['moi']));
    }

    /**
     * Un essai précédent est resté sans réponse : la tâche existe peut-être déjà.
     *
     * @return ?array<string, mixed>
     */
    private function dejaCreee(TacheTaskFlow $lien, Tache $tache): ?array
    {
        $titre = $this->titre($tache);
        $prises = TacheTaskFlow::query()->whereNotNull('taskflow_id')->pluck('taskflow_id')->flip();

        foreach ($this->taskFlow()->tachesOuvertes(mb_substr($titre, 0, 90)) as $candidate) {
            if ($candidate['titre'] === $titre && ! $prises->has($candidate['id'])
                && $candidate['creee_le'] !== null && $candidate['creee_le'] >= $lien->tentee_at->copy()->subDay()->toDateString()) {
                return $this->valeurs($candidate);
            }
        }

        return null;
    }

    private function modifierLaBas(TacheTaskFlow $lien): void
    {
        $tache = $lien->tache;
        $ici = $this->ici($tache);
        $avant = $lien->reference['ici'] ?? [];

        // Seulement ce qui a changé dans Donalde : un changement fait dans TASKFLOW n'est pas écrasé.
        $changes = array_filter($this->pourTaskFlow($tache), fn (mixed $v, string $champ): bool => ($avant[self::CHAMPS[$champ]] ?? null) !== $ici[self::CHAMPS[$champ]], ARRAY_FILTER_USE_BOTH);
        if (($avant['description'] ?? null) !== $ici['description']) {
            $changes['description'] = $tache->description === null ? null : Str::limit($tache->description, 9000);
        }
        $responsables = $lien->responsables;
        if ($lien->noms !== null) {
            $responsables = $this->reconnaitre($lien->noms);
            $changes['assignee_ids'] = array_column($responsables, 'id');
        }

        try {
            $fiche = $this->valeurs($changes === [] ? $this->taskFlow()->lire($lien->taskflow_id) : $this->taskFlow()->modifierTache($lien->taskflow_id, $changes), $lien->reference['la_bas'] ?? []);
        } catch (RequestException $exception) {
            throw_unless($exception->response->notFound(), $exception);
            $lien->update(['etat' => TacheTaskFlow::DISPARUE]);

            return;
        }

        $this->appliquer($lien, $fiche, array_values(array_intersect_key(self::CHAMPS, $changes)));
        $this->accorder($lien, $tache, $fiche, ['responsables' => $responsables]);
    }

    private const CHAMPS = ['title' => 'titre', 'status' => 'statut', 'priority' => 'priorite', 'due_date' => 'echeance'];

    private function retirerLaBas(TacheTaskFlow $lien): void
    {
        if ($lien->taskflow_id === null && $lien->tentee_at !== null && $lien->tache !== null) {
            $lien->taskflow_id = $this->dejaCreee($lien, $lien->tache)['id'] ?? null;
        }

        if ($lien->taskflow_id !== null) {
            try {
                $this->taskFlow()->supprimerTache($lien->taskflow_id);
                AuditLog::noter('taskflow.tache_retiree', $lien->tache, ['taskflow' => $lien->taskflow_id], 'donalde');
            } catch (RequestException $exception) {
                throw_unless($exception->response->notFound(), $exception);
            }
        }

        $lien->fill(['etat' => TacheTaskFlow::RETIREE, 'taskflow_id' => null, 'reference' => null, 'erreur' => null, 'essais' => 0, 'tentee_at' => null, 'prochain_essai_at' => null])->save();
    }

    /**
     * Écrit dans Donalde ce qui a changé dans TASKFLOW depuis le dernier accord.
     *
     * @param  array{id: int, titre: string, statut: string, priorite: ?string, echeance: ?string}  $nouveau
     * @param  list<string>  $sauf  Champs que Donalde vient d'envoyer
     * @return list<string>
     */
    private function appliquer(TacheTaskFlow $lien, array $nouveau, array $sauf = []): array
    {
        $avant = $lien->reference['la_bas'] ?? [];
        $change = fn (string $champ): bool => ! in_array($champ, $sauf, true) && ($avant[$champ] ?? null) !== $nouveau[$champ];
        $tache = $lien->tache;

        $champs = [];
        if ($change('titre')) {
            $champs['titre'] = $nouveau['titre'];
        }
        if ($change('echeance')) {
            $champs['echeance_at'] = $nouveau['echeance'] === null ? null
                : Carbon::parse($nouveau['echeance'])->setTimeFrom($tache->echeance_at ?? Carbon::parse('00:00'));
        }
        if ($change('priorite') && $this->priorite($tache->priorite) !== $nouveau['priorite']) {
            $champs['priorite'] = match ($nouveau['priorite']) {
                'high' => Priorite::Haute,
                'low' => Priorite::Basse,
                default => Priorite::Normale,
            };
        }
        if ($change('statut')) {
            $champs['statut'] = match ($nouveau['statut']) {
                'done' => StatutTache::Faite,
                'in_progress' => StatutTache::EnCours,
                'review' => StatutTache::EnAttente,
                default => StatutTache::AFaire,
            };
            $champs['terminee_at'] = $nouveau['statut'] === 'done' ? ($tache->terminee_at ?? now()) : null;
        }

        if ($champs !== []) {
            $this->pendantLecture(fn (): bool => $tache->update($champs));
            AuditLog::noter('taskflow.tache_recue', $tache, ['champs' => array_keys($champs)], 'taskflow');
        }

        return array_keys($champs);
    }

    // ----- Outils internes -----

    /**
     * Les deux côtés sont d'accord : c'est à partir d'ici qu'un changement se remarque.
     *
     * @param  array<string, mixed>  $la_bas
     * @param  array<string, mixed>  $autres
     */
    private function accorder(TacheTaskFlow $lien, Tache $tache, array $la_bas, array $autres = []): void
    {
        $ici = $this->ici($tache);
        $lien->fill([
            ...$autres,
            'taskflow_id' => $la_bas['id'],
            'noms' => null,
            'reference' => ['ici' => $ici, 'la_bas' => $la_bas],
            'etat' => TacheTaskFlow::LIEE,
            'erreur' => null,
            'essais' => 0,
            'tentee_at' => null,
            'prochain_essai_at' => null,
        ])->save();

        // Modifiée pendant l'envoi : le reste part au prochain passage.
        $actuelle = Tache::withTrashed()->find($tache->id);
        if ($actuelle?->trashed()) {
            $this->aRetirer($lien);
        } elseif ($actuelle !== null && $this->ici($actuelle) !== $ici) {
            $lien->update(['etat' => TacheTaskFlow::A_ENVOYER]);
        }
    }

    /**
     * @param  list<string>  $noms
     * @return list<array{id: int, nom: string}>
     */
    private function reconnaitre(array $noms): array
    {
        $this->employes ??= $this->taskFlow()->employes();

        $reconnus = [];
        foreach ($noms as $nom) {
            $trouves = $this->chercherCollaborateur($nom, $this->employes);
            if (count($trouves) !== 1) {
                throw new NomInconnu(
                    "« {$nom} » ".($trouves === [] ? 'ne correspond à aucun collaborateur de TaskFlow' : 'correspond à plusieurs collaborateurs de TaskFlow'),
                    array_column($trouves !== [] ? $trouves : array_filter($this->employes, fn (array $e): bool => $e['actif']), 'nom'),
                );
            }
            $reconnus[$trouves[0]['id']] = ['id' => $trouves[0]['id'], 'nom' => $trouves[0]['nom']];
        }

        return array_values($reconnus);
    }

    /**
     * @return array{title: string, status: string, priority: string, due_date: ?string}
     */
    private function pourTaskFlow(Tache $tache): array
    {
        return [
            'title' => $this->titre($tache),
            'status' => match ($tache->statut) {
                StatutTache::Faite => 'done',
                StatutTache::EnCours => 'in_progress',
                default => 'open',
            },
            'priority' => $this->priorite($tache->priorite),
            'due_date' => $tache->echeance_at?->toDateString(),
        ];
    }

    /**
     * @return array{titre: string, statut: string, priorite: int, echeance: ?string, description: ?string}
     */
    private function ici(Tache $tache): array
    {
        return [
            'titre' => $tache->titre,
            'statut' => $tache->statut->value,
            'priorite' => $tache->priorite->value,
            'echeance' => $tache->echeance_at?->toDateString(),
            'description' => $tache->description === null ? null : hash('xxh128', $tache->description),
        ];
    }

    /**
     * Fiche rendue par une écriture (champs de l'API) ou ligne déjà mise au format de Donalde.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $avant  Dernières valeurs connues, pour un champ absent de la réponse
     * @return array{id: int, titre: string, statut: string, priorite: ?string, echeance: ?string}
     */
    private function valeurs(array $fiche, array $avant = []): array
    {
        // Une réponse incomplète ne vaut pas effacement.
        $lire = function (string $ici, string $api, mixed $defaut = null) use ($fiche, $avant): mixed {
            foreach ([$ici, $api] as $champ) {
                if (array_key_exists($champ, $fiche)) {
                    return $fiche[$champ];
                }
            }

            return $avant[$ici] ?? $defaut;
        };

        return [
            'id' => (int) ($fiche['id'] ?? 0),
            'titre' => $this->propre((string) $lire('titre', 'title', '')) ?: ($avant['titre'] ?? 'Sans titre'),
            'statut' => (string) $lire('statut', 'status', 'open'),
            'priorite' => $lire('priorite', 'priority'),
            'echeance' => $lire('echeance', 'due_date'),
        ];
    }

    /**
     * @param  array<string, mixed>  $ligne
     * @return list<array{id: int, nom: string}>
     */
    private function responsables(array $ligne): array
    {
        return array_values(array_map(fn (array $r): array => ['id' => $r['id'], 'nom' => $r['nom']], $ligne['responsables'] ?? []));
    }

    private function titre(Tache $tache): string
    {
        return $this->propre($tache->titre) ?: 'Sans titre';
    }

    /** Même mise en forme que les titres lus dans TASKFLOW. */
    private function propre(string $titre): string
    {
        return Str::limit(Str::squish(strip_tags($titre)), 160);
    }

    private function priorite(Priorite $priorite): string
    {
        return match ($priorite) {
            Priorite::Urgente, Priorite::Haute => 'high',
            Priorite::Normale => 'medium',
            Priorite::Basse => 'low',
        };
    }

    private function phrase(TacheTaskFlow $lien): string
    {
        $noms = implode(', ', $lien->etat === TacheTaskFlow::LIEE ? array_column($lien->responsables ?? [], 'nom') : ($lien->noms ?? []));

        return match ($lien->etat) {
            TacheTaskFlow::LIEE => 'Aussi dans TaskFlow'.($noms !== '' ? ", confiée à {$noms}" : '').'.',
            TacheTaskFlow::A_ENVOYER => match (true) {
                ! $this->taskFlow()->estConfigure() || $this->taskFlow()->lectureSeule() => 'TaskFlow : configuration pas terminée. La tâche est gardée dans Donalde et partira toute seule ensuite'.($noms !== '' ? ", confiée à {$noms}" : '').'.',
                $lien->essais > 0 => 'TaskFlow ne répond pas pour le moment. La tâche est gardée dans Donalde et repartira toute seule.',
                default => 'Elle part dans TaskFlow dans la minute.',
            },
            TacheTaskFlow::A_RETIRER => 'Elle sera aussi retirée de TaskFlow'.($this->peutEcrire() ? ' dans la minute.' : ' dès que possible.'),
            TacheTaskFlow::RETIREE => 'Retirée aussi de TaskFlow.',
            TacheTaskFlow::DISPARUE => 'Elle n’est plus dans TaskFlow.',
            TacheTaskFlow::REFUSEE => 'Pas encore dans TaskFlow : '.($lien->erreur ?? 'refusée').'.',
            default => '',
        };
    }

    private function aEnvoyer(TacheTaskFlow $lien): void
    {
        $lien->fill(['etat' => TacheTaskFlow::A_ENVOYER, 'erreur' => null, 'essais' => 0, 'prochain_essai_at' => $this->contexte->messageUtilisateurId() !== null ? now()->addMinutes(2) : null])->save();
    }

    private function aRetirer(TacheTaskFlow $lien): void
    {
        if ($lien->taskflow_id === null && $lien->tentee_at === null) {
            // Jamais partie : il n'y a rien à retirer.
            $lien->delete();

            return;
        }

        $lien->fill(['etat' => TacheTaskFlow::A_RETIRER, 'erreur' => null, 'essais' => 0, 'prochain_essai_at' => null])->save();
    }

    private function lien(Tache $tache): ?TacheTaskFlow
    {
        return TacheTaskFlow::query()->where('tache_id', $tache->id)->first();
    }

    private function estDuCabinet(Tache $tache): bool
    {
        return in_array($tache->pole, Pole::professionnels(), true);
    }

    /** Un ordre du propriétaire dans la discussion, ou son propre geste à l'écran. */
    private function autorise(): bool
    {
        if ($this->contexte->messageUtilisateurId() !== null) {
            return $this->contexte->ordreDuProprietaire() !== null;
        }

        $utilisateur = auth()->user();

        return $utilisateur?->role === Role::Proprietaire && $utilisateur->actif;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $ecrire
     * @return T
     */
    public function pendantLecture(callable $ecrire): mixed
    {
        $this->enLecture = true;
        try {
            return $ecrire();
        } finally {
            $this->enLecture = false;
        }
    }

    /** Relu à chaque fois : la liaison peut être réglée pendant la vie du programme. */
    private function taskFlow(): TaskFlow
    {
        return app(TaskFlow::class);
    }
}

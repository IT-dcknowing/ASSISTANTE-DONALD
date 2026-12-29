<?php

namespace Donalde\Suite;

use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\HubRapportsController;
use App\Http\Controllers\PlanTiersController;
use App\Models\Abonnement;
use App\Models\Brouillon;
use App\Models\Cabinet;
use App\Models\CodeJournal;
use App\Models\Company;
use App\Models\EcritureComptable;
use App\Models\ExerciceComptable;
use App\Models\PlanComptable;
use App\Models\PlanTiers;
use App\Models\User;
use App\Services\Rattachements;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * ComptaFlow : entreprises, états comptables, écritures et tiers. Donalde y prépare
 * des brouillons ; aucune fonction d'ici ne touche une écriture enregistrée.
 */
class Comptaflow extends Acces
{
    public function comptes(array $mots): array
    {
        $trouves = $mots === [] ? collect() : $this->chercherComptes(User::query()->with('company'), ['name', 'last_name', 'email_adresse'], 'company_id', $mots)->limit(50)->get();
        if ($trouves->isEmpty()) {
            $trouves = User::query()->with('company')->where('role', 'super_admin')->limit(20)->get();
        }

        return $trouves->filter(fn (User $u): bool => $this->motifDeRefus($u) === null)
            ->map(fn (User $u): array => $this->identite($u) + ['company' => $u->company?->company_name])->values()->all();
    }

    protected function chercherCompte(int $id): ?Authenticatable
    {
        return User::query()->find($id);
    }

    protected function motifDeRefus(Authenticatable $compte): ?string
    {
        return $compte->motifBlocageConnexion() !== null ? 'Ce compte ComptaFlow, ou son entreprise, est bloqué ou désactivé.' : null;
    }

    protected function identite(Authenticatable $compte): array
    {
        return [
            'id' => $compte->id,
            'name' => trim("{$compte->name} {$compte->last_name}"),
            'role' => match (true) {
                $compte->isPrimarySuperAdmin() => 'Super administrateur',
                $compte->isSuperAdmin() => 'Super administrateur secondaire',
                $compte->isAdmin() => 'Administrateur',
                default => 'Collaborateur',
            },
        ];
    }

    protected function perimetre(): ?array
    {
        return match (true) {
            $this->compte->isPrimarySuperAdmin() => null,
            $this->compte->isSuperAdmin() => array_map(intval(...), (array) $this->compte->supervised_companies),
            default => Rattachements::comptabilitesDe($this->compte),
        };
    }

    protected function entrepriseDuCompte(): int
    {
        return (int) $this->compte->company_id;
    }

    protected function requeteEntreprises(): Builder
    {
        return Company::query();
    }

    protected function nomEntreprise(): string
    {
        return 'company_name';
    }

    /** ComptaFlow filtre ses données sur l'entreprise ouverte : c'est elle qu'on ouvre. */
    protected function entrepriseVisee(array $donnees): int
    {
        $id = parent::entrepriseVisee($donnees);
        session(['current_company_id' => $id]);

        return $id;
    }

    public function ensemble(array $donnees): array
    {
        $entreprises = $this->visibles();
        $ids = (clone $entreprises)->pluck('id');
        $cabinets = (clone $entreprises)->whereNotNull('cabinet_id')->distinct()->pluck('cabinet_id');
        $abonnements = $this->abonnementsVisibles($ids, $cabinets)->get();
        $ecritures = EcritureComptable::withoutGlobalScopes()->whereIn('company_id', $ids)->where('created_at', '>=', today()->startOfMonth());

        return ['data' => [
            'entreprises' => $ids->count(),
            'nouvelles_ce_mois' => (clone $entreprises)->where('created_at', '>=', today()->startOfMonth())->count(),
            'bloquees' => (clone $entreprises)->where('is_blocked', true)->count(),
            'cabinets' => $this->perimetre() === null ? Cabinet::query()->count() : $cabinets->count(),
            'utilisateurs' => $this->perimetre() === null ? User::query()->count() : User::query()->whereIn('company_id', $ids)->count(),
            'abonnements_par_etat' => $abonnements->countBy(fn (Abonnement $a): string => Abonnement::libelleEtat($a->etat()))->all(),
            'lignes_ecriture_saisies_ce_mois' => $ecritures->count(),
        ]];
    }

    public function entreprises(array $donnees): array
    {
        $d = $this->valider($donnees, ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer']]);

        return $this->paginer($this->rechercher($this->visibles(), ['company_name'], $d['q'] ?? null)->orderBy('company_name'), $d, fn (Company $c): array => $this->resumeEntreprise($c));
    }

    public function entreprise(string $id, array $donnees): array
    {
        $c = $this->visibles()->findOrFail((int) $id);
        $ecritures = EcritureComptable::withoutGlobalScopes()->where('company_id', $c->id);

        return ['data' => $this->resumeEntreprise($c) + [
            'activite' => $c->activity, 'regime' => $c->regime, 'ncc' => $c->ncc, 'telephone' => $c->phone_number, 'email' => $c->email_adresse,
            'responsable' => trim((string) User::query()->find($c->user_id)?->name.' '.User::query()->find($c->user_id)?->last_name) ?: null,
            'utilisateurs' => Rattachements::personnesDe($c)->count(),
            'lignes_ecriture' => (clone $ecritures)->count(),
            'derniere_ecriture' => $this->jour((clone $ecritures)->max('date')),
            'exercices' => $this->exercicesDe($c->id),
        ]];
    }

    public function abonnements(array $donnees): array
    {
        $d = $this->valider($donnees, ['state' => ['nullable', 'in:expired,soon,active,blocked'], 'page' => ['nullable', 'integer']]);
        $entreprises = $this->visibles();
        $requete = $this->abonnementsVisibles((clone $entreprises)->pluck('id'), (clone $entreprises)->whereNotNull('cabinet_id')->distinct()->pluck('cabinet_id'))->with(['offre', 'cabinet', 'company']);
        $jour = today()->toDateString();
        match ($d['state'] ?? null) {
            'expired' => $requete->where('date_echeance', '<', $jour),
            'soon' => $requete->where('bloque_manuellement', false)->whereBetween('date_echeance', [$jour, today()->addDays(Abonnement::JOURS_ALERTE)->toDateString()]),
            'active' => $requete->where('bloque_manuellement', false)->where(fn (Builder $r) => $r->whereNull('date_echeance')->orWhere('date_echeance', '>=', $jour)),
            'blocked' => $requete->where('bloque_manuellement', true),
            default => null,
        };

        return $this->paginer($requete->orderByRaw('date_echeance IS NULL, date_echeance'), $d, fn (Abonnement $a): array => [
            'id' => $a->id, 'titulaire' => $a->nomTitulaire(), 'type' => $a->estCabinet() ? 'cabinet' : 'entreprise', 'offre' => $a->libelleOffre(),
            'periodicite' => Abonnement::PERIODICITES[$a->periodicite] ?? $a->periodicite, 'etat' => Abonnement::libelleEtat($a->etat()),
            'echeance' => $this->jour($a->date_echeance), 'jours_restants' => $a->joursRestants(), 'montant_renouvellement' => $a->montantRenouvellement(),
        ]);
    }

    public function exercices(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $this->valider($donnees, $this->ciblage());

        return ['data' => $this->exercicesDe($entreprise), 'company' => $this->libelleEntreprise($entreprise)];
    }

    public function chiffres(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['exercise_id' => ['nullable', 'integer']]);

        return $this->lire($this->appeler([DashboardApiController::class, 'kpis'], 'GET', ['company_id' => $entreprise, 'exercice_id' => $this->exerciceDe($entreprise, $d)]));
    }

    public function rapport(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + [
            'report' => ['required', 'in:'.implode(',', HubRapportsController::CLES)], 'exercise_id' => ['nullable', 'integer'], 'month' => ['nullable', 'integer', 'between:1,12'],
            'compte' => ['nullable', 'string', 'max:20'], 'tiers' => ['nullable', 'string', 'max:60'], 'page' => ['nullable', 'integer'],
        ]);

        return $this->lire($this->appeler([HubRapportsController::class, 'show'], 'GET', [
            'company_id' => $entreprise, 'exercice_id' => $this->exerciceDe($entreprise, $d), 'month' => $d['month'] ?? null,
            'compte' => $d['compte'] ?? null, 'tiers' => $d['tiers'] ?? null, 'page' => $d['page'] ?? null,
        ], $d['report']));
    }

    public function ecritures(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + [
            'q' => ['nullable', 'string', 'max:100'], 'account' => ['nullable', 'string', 'regex:/^\d{1,12}$/'], 'journal' => ['nullable', 'string', 'max:20'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'page' => ['nullable', 'integer'],
        ]);
        $requete = $this->rechercher(EcritureComptable::withoutGlobalScopes()->where('company_id', $entreprise), ['description_operation', 'reference_piece', 'n_saisie'], $d['q'] ?? null)
            ->when($d['account'] ?? null, fn (Builder $r, string $c) => $r->whereIn('plan_comptable_id', PlanComptable::withoutGlobalScopes()->where('company_id', $entreprise)->where('numero_de_compte', 'like', $c.'%')->select('id')))
            ->when($d['journal'] ?? null, fn (Builder $r, string $j) => $r->whereIn('code_journal_id', CodeJournal::withoutGlobalScopes()->where('company_id', $entreprise)->where('code_journal', $j)->select('id')))
            ->when($d['from'] ?? null, fn (Builder $r, string $j) => $r->where('date', '>=', $j))
            ->when($d['to'] ?? null, fn (Builder $r, string $j) => $r->where('date', '<=', $j.' 23:59:59'));
        $totaux = (clone $requete)->selectRaw('COALESCE(SUM(debit), 0) as debit, COALESCE(SUM(credit), 0) as credit')->toBase()->first();
        $comptes = PlanComptable::withoutGlobalScopes()->where('company_id', $entreprise)->get(['id', 'numero_de_compte', 'intitule'])->keyBy('id');
        $journaux = CodeJournal::withoutGlobalScopes()->where('company_id', $entreprise)->pluck('code_journal', 'id');
        $tiers = PlanTiers::withoutGlobalScopes()->where('company_id', $entreprise)->pluck('intitule', 'id');

        return $this->paginer($requete->orderByDesc('date')->orderByDesc('id'), $d, fn (EcritureComptable $e): array => [
            'id' => $e->id, 'date' => $this->jour($e->date), 'numero' => $e->n_saisie, 'journal' => $journaux[$e->code_journal_id] ?? null,
            'compte' => $comptes[$e->plan_comptable_id]->numero_de_compte ?? null, 'intitule' => $comptes[$e->plan_comptable_id]->intitule ?? null,
            'tiers' => $tiers[$e->plan_tiers_id] ?? null, 'libelle' => $e->description_operation, 'piece' => $e->reference_piece,
            'debit' => (float) $e->debit, 'credit' => (float) $e->credit, 'etat' => $e->statut,
        ]) + ['totaux' => ['debit' => (float) $totaux->debit, 'credit' => (float) $totaux->credit], 'company' => $this->libelleEntreprise($entreprise)];
    }

    public function tiers(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', 'in:client,fournisseur'], 'page' => ['nullable', 'integer']]);
        $requete = $this->rechercher(PlanTiers::withoutGlobalScopes()->where('company_id', $entreprise), ['intitule', 'numero_de_tiers', 'ncc'], $d['q'] ?? null)
            ->when($d['type'] ?? null, fn (Builder $r, string $t) => $r->where('type_de_tiers', 'like', $t.'%'));

        return $this->paginer($requete->orderBy('intitule'), $d, fn (PlanTiers $t): array => $this->resumeTiers($t)) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function untiers(string $id, array $donnees): array
    {
        return ['data' => $this->resumeTiers($this->tiersVisible((int) $id))];
    }

    /** Numéro et création par ComptaFlow lui-même (écran Plan tiers). */
    public function creerTiers(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + [
            'name' => ['required', 'string', 'max:190'], 'type' => ['required', 'in:client,fournisseur'], ...$this->reglesCoordonnees(), 'ncc' => ['nullable', 'string', 'max:50'],
        ]);
        $racine = $d['type'] === 'client' ? '411' : '401';
        if (PlanTiers::withoutGlobalScopes()->where('company_id', $entreprise)->where('intitule', $d['name'])->where('numero_de_tiers', 'like', substr($racine, 0, 2).'%')->exists()) {
            throw new Refus("« {$d['name']} » existe déjà dans les tiers de cette entreprise.", 409);
        }
        $collectif = PlanComptable::withoutGlobalScopes()->where('company_id', $entreprise)->where('numero_de_compte', 'like', $racine.'%')->orderBy('numero_de_compte')->first()
            ?? throw new Refus("Le compte {$racine} manque au plan comptable de cette entreprise.");

        $numero = json_decode((string) app(PlanTiersController::class)->getDernierNumero($racine)->getContent(), true);
        $numero = collect(is_array($numero) ? $numero : [])->first(fn (mixed $v): bool => (is_string($v) || is_int($v)) && str_starts_with((string) $v, $racine));
        if ($numero === null) {
            throw new Refus('ComptaFlow n’a pas donné de numéro pour ce tiers.', 409);
        }

        $reponse = $this->appeler([PlanTiersController::class, 'store'], 'POST', [
            'numero_de_tiers' => (string) $numero, 'compte_general' => $collectif->id, 'intitule' => trim($d['name']), 'type_de_tiers' => $d['type'] === 'client' ? 'Client' : 'Fournisseur',
            'ncc' => $d['ncc'] ?? null, 'email' => $d['email'] ?? null, 'telephone' => $d['phone'] ?? null, 'adresse' => $d['address'] ?? null,
        ]);
        $cree = PlanTiers::withoutGlobalScopes()->where('company_id', $entreprise)->where('numero_de_tiers', (string) $numero)->latest('id')->first();
        if ($reponse->getStatusCode() >= 400 || $cree === null) {
            throw new Refus('ComptaFlow a refusé la création de ce tiers.', 409);
        }

        return ['data' => $this->resumeTiers($cree)];
    }

    public function modifierTiers(string $id, array $donnees): array
    {
        $d = $this->valider($donnees, $this->reglesCoordonnees());
        $tiers = $this->tiersVisible((int) $id);
        session(['current_company_id' => (int) $tiers->company_id]);
        $tiers->update(collect(['phone' => 'telephone', 'email' => 'email', 'address' => 'adresse'])
            ->filter(fn (string $colonne, string $champ): bool => array_key_exists($champ, $d))
            ->mapWithKeys(fn (string $colonne, string $champ): array => [$colonne => $d[$champ]])->all());

        return $this->untiers($id, []);
    }

    public function brouillons(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['page' => ['nullable', 'integer']]);
        $requete = Brouillon::query()->where('company_id', $entreprise)->whereNotNull('batch_id')->toBase()
            ->selectRaw('batch_id, MIN(date) as jour, MIN(description_operation) as libelle, MIN(source) as source, COUNT(*) as nb, SUM(debit) as debit, SUM(credit) as credit, MAX(created_at) as cree')
            ->groupBy('batch_id')->orderByDesc('cree');

        return $this->paginer($requete, $d, fn (object $b): array => [
            'id' => $b->batch_id, 'name' => $b->libelle, 'date' => $this->jour($b->jour), 'nombre_de_lignes' => (int) $b->nb, 'debit' => (float) $b->debit, 'credit' => (float) $b->credit, 'origine' => $b->source,
        ]) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function brouillon(string $id, array $donnees): array
    {
        $lignes = $this->lignesDuBrouillon($id);
        $premiere = $lignes->first();
        $comptes = PlanComptable::withoutGlobalScopes()->whereKey($lignes->pluck('plan_comptable_id')->filter())->get()->keyBy('id');
        $tiers = PlanTiers::withoutGlobalScopes()->whereKey($lignes->pluck('plan_tiers_id')->filter())->pluck('intitule', 'id');

        return ['data' => [
            'id' => $id, 'name' => $premiere->description_operation, 'date' => $this->jour($premiere->date), 'reference' => $premiere->reference_piece,
            'journal' => CodeJournal::withoutGlobalScopes()->whereKey($premiere->code_journal_id)->value('code_journal'), 'company' => $this->libelleEntreprise((int) $premiere->company_id),
            'debit' => (float) $lignes->sum('debit'), 'credit' => (float) $lignes->sum('credit'), 'etat' => 'brouillon, pas encore une écriture',
            'lignes' => $lignes->map(fn (Brouillon $l): array => [
                'compte' => $comptes[$l->plan_comptable_id]->numero_de_compte ?? null, 'intitule' => $comptes[$l->plan_comptable_id]->intitule ?? null,
                'tiers' => $tiers[$l->plan_tiers_id] ?? null, 'debit' => (float) $l->debit, 'credit' => (float) $l->credit,
            ])->all(),
        ]];
    }

    /** Mêmes colonnes que le bouton « Enregistrer en brouillon » de ComptaFlow. */
    public function creerBrouillon(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + [
            'date' => ['required', 'date_format:Y-m-d'], 'journal' => ['required', 'string', 'max:20'], 'label' => ['required', 'string', 'max:255'], 'reference' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:2', 'max:200'], 'lines.*.account' => ['required', 'regex:/^\d{2,12}$/'], 'lines.*.thirdparty_id' => ['nullable', 'integer'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'], 'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
        ]);
        $exercice = ExerciceComptable::withoutGlobalScopes()->where('company_id', $entreprise)->where('cloturer', 0)
            ->where('date_debut', '<=', $d['date'])->where('date_fin', '>=', $d['date'])->first()
            ?? throw new Refus('Aucun exercice ouvert de cette entreprise ne contient cette date.');
        $journal = CodeJournal::withoutGlobalScopes()->where('company_id', $entreprise)->where('code_journal', $d['journal'])->first()
            ?? throw new Refus("Le journal {$d['journal']} n’existe pas dans cette entreprise.");

        $lignes = [];
        foreach (array_values($d['lines']) as $i => $ligne) {
            $numero = $i + 1;
            $debit = (float) ($ligne['debit'] ?? 0);
            $credit = (float) ($ligne['credit'] ?? 0);
            if (($debit > 0) === ($credit > 0)) {
                throw new Refus("Ligne {$numero} : un débit ou un crédit, pas les deux ni aucun.");
            }
            $lignes[] = [
                'plan_comptable_id' => $this->compteComptable($entreprise, (string) $ligne['account'], $numero),
                'plan_tiers_id' => isset($ligne['thirdparty_id'])
                    ? (PlanTiers::withoutGlobalScopes()->where('company_id', $entreprise)->whereKey((int) $ligne['thirdparty_id'])->value('id') ?? throw new Refus("Ligne {$numero} : ce tiers n’est pas dans cette entreprise."))
                    : null,
                'debit' => $debit, 'credit' => $credit,
            ];
        }
        $ecart = round(array_sum(array_column($lignes, 'debit')) - array_sum(array_column($lignes, 'credit')), 2);
        if ($ecart !== 0.0) {
            throw new Refus('L’écriture n’est pas équilibrée : débit et crédit diffèrent de '.number_format(abs($ecart), 2, ',', ' ').' FCFA.');
        }

        $lot = (string) Str::uuid();
        foreach ($lignes as $ligne) {
            Brouillon::create($ligne + [
                'batch_id' => $lot, 'source' => 'manuel', 'date' => $d['date'], 'description_operation' => trim($d['label']), 'reference_piece' => $d['reference'] ?? null, 'plan_analytique' => 0,
                'code_journal_id' => $journal->id, 'exercices_comptables_id' => $exercice->id, 'user_id' => $this->compte->id, 'company_id' => $entreprise,
            ]);
        }

        return $this->brouillon($lot, []);
    }

    public function supprimerBrouillon(string $id, array $donnees): array
    {
        $lignes = $this->lignesDuBrouillon($id);
        Brouillon::query()->where('batch_id', $id)->where('company_id', $lignes->first()->company_id)->delete();

        return ['ok' => true];
    }

    /** @return Collection<int, Brouillon> */
    private function lignesDuBrouillon(string $id): Collection
    {
        $lignes = Brouillon::query()->where('batch_id', $id)->whereIn('company_id', $this->visibles()->select('id'))->orderBy('id')->get();

        return $lignes->isNotEmpty() ? $lignes : throw new Refus('Brouillon introuvable.', 404);
    }

    /** Numéro exact, suivi de zéros, ou début d'un seul compte. */
    private function compteComptable(int $entreprise, string $numero, int $ligne): int
    {
        $comptes = PlanComptable::withoutGlobalScopes()->where('company_id', $entreprise)->where('numero_de_compte', 'like', $numero.'%')->orderBy('numero_de_compte')->pluck('numero_de_compte', 'id');
        $exact = $comptes->filter(fn (mixed $n): bool => rtrim(substr((string) $n, strlen($numero)), '0') === '');
        if ($exact->isEmpty() && $comptes->count() > 1) {
            throw new Refus("Ligne {$ligne} : plusieurs comptes commencent par {$numero}, précise lequel : ".$comptes->take(8)->implode(', ').'.');
        }

        return $exact->keys()->first() ?? $comptes->keys()->first() ?? throw new Refus("Ligne {$ligne} : le compte {$numero} n’existe pas dans le plan comptable de cette entreprise.");
    }

    private function tiersVisible(int $id): PlanTiers
    {
        return PlanTiers::withoutGlobalScopes()->whereIn('company_id', $this->visibles()->select('id'))->findOrFail($id);
    }

    private function abonnementsVisibles(Collection $entreprises, Collection $cabinets): Builder
    {
        return Abonnement::query()->when($this->perimetre() !== null, fn (Builder $r) => $r->where(fn (Builder $t) => $t->whereIn('company_id', $entreprises)->orWhereIn('cabinet_id', $cabinets)));
    }

    private function exerciceDe(int $entreprise, array $d): ?int
    {
        if (! isset($d['exercise_id'])) {
            return null;
        }

        return ExerciceComptable::withoutGlobalScopes()->where('company_id', $entreprise)->whereKey((int) $d['exercise_id'])->value('id') ?? throw new Refus('Cet exercice n’est pas celui de cette entreprise.', 404);
    }

    private function exercicesDe(int $entreprise): array
    {
        return ExerciceComptable::withoutGlobalScopes()->where('company_id', $entreprise)->orderByDesc('date_debut')->limit(15)->get()->map(fn (ExerciceComptable $e): array => [
            'id' => $e->id, 'name' => $e->intitule, 'du' => $this->jour($e->date_debut), 'au' => $this->jour($e->date_fin), 'cloture' => (bool) $e->cloturer, 'actif' => (bool) $e->is_active,
        ])->all();
    }

    private function ciblage(): array
    {
        return ['company_id' => ['nullable'], 'company' => ['nullable', 'string', 'max:190']];
    }

    private function reglesCoordonnees(): array
    {
        return ['phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email', 'max:190'], 'address' => ['nullable', 'string', 'max:255']];
    }

    private function resumeEntreprise(Company $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->company_name, 'cabinet' => $c->cabinet_id ? Cabinet::query()->whereKey($c->cabinet_id)->value('nom') : null,
            'active' => (bool) $c->is_active && ! $c->is_blocked, 'reliee_a_selflow' => (bool) $c->selflow_company_id, 'creee_le' => $this->jour($c->created_at),
        ];
    }

    private function resumeTiers(PlanTiers $t): array
    {
        return [
            'id' => $t->id, 'name' => $t->intitule, 'numero' => $t->numero_de_tiers, 'type' => $t->type_de_tiers, 'phone' => $t->telephone, 'email' => $t->email,
            'address' => $t->adresse, 'ncc' => $t->ncc, 'company' => $this->libelleEntreprise((int) $t->company_id),
        ];
    }
}

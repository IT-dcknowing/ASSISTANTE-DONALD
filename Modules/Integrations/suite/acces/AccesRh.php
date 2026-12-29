<?php

namespace Donalde\Suite;

use App\Http\Controllers\Api\DashboardApiController;
use App\Models\Company;
use App\Models\User;
use App\Services\WeeklyAttendanceReportService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Contracts\Models\Contract;
use Modules\Employees\Models\Employee;
use Modules\Leaves\Http\Controllers\LeavesController;
use Modules\Leaves\Models\Leave;
use Modules\Time\Models\Pointeuse;

/**
 * Partie commune à RH Flow et GP Flow, bâtis sur le même socle : entreprises,
 * employés, contrats, congés, pointages. Aucun salaire ni compte bancaire ne sort.
 */
abstract class AccesRh extends Acces
{
    private const TYPES = ['super_admin' => 'Super administrateur', 'company' => 'Compte entreprise', 'hr' => 'Responsable RH', 'paie' => 'Responsable paie'];

    private const ETATS_CONGE = [
        'pending' => ['Pending', 'pending', 'En attente'],
        'approved' => ['Approuvé', 'Approved', 'Démarré', 'Terminé'],
        'refused' => ['Rejeté', 'Rejected', 'rejected'],
        'current' => ['Approuvé', 'Démarré'],
    ];

    public function comptes(array $mots): array
    {
        $requete = fn (): Builder => User::query()->whereIn('type', array_keys(self::TYPES));
        $trouves = $mots === [] ? collect() : $this->chercherComptes($requete(), ['name', 'username', 'email'], 'company_id', $mots)->limit(50)->get();
        if ($trouves->isEmpty()) {
            $trouves = $requete()->where('type', 'super_admin')->limit(20)->get();
        }

        return $trouves->filter(fn (User $u): bool => $this->motifDeRefus($u) === null)
            ->map(fn (User $u): array => $this->identite($u) + ['company' => Company::query()->whereKey((int) $u->company_id)->value('name')])->values()->all();
    }

    protected function chercherCompte(int $id): ?Authenticatable
    {
        return User::query()->find($id);
    }

    protected function motifDeRefus(Authenticatable $compte): ?string
    {
        $nom = $this->application['titre'];

        return match (true) {
            (int) ($compte->getRawOriginal('is_active') ?? 1) === 0 || (int) ($compte->getRawOriginal('active_status') ?? 1) === 0 => "Ce compte {$nom} n’est pas actif.",
            ! isset(self::TYPES[$compte->type]) => "Ce compte {$nom} est celui d’un employé : reliez un compte entreprise, RH ou super administrateur.",
            $compte->type !== 'super_admin' && ! $compte->company_id => "Ce compte {$nom} n’a pas d’entreprise.",
            default => null,
        };
    }

    protected function identite(Authenticatable $compte): array
    {
        return ['id' => $compte->id, 'name' => trim((string) $compte->name), 'role' => self::TYPES[$compte->type] ?? (string) $compte->type];
    }

    protected function perimetre(): ?array
    {
        return $this->compte->type === 'super_admin' ? null : [(int) $this->compte->company_id];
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
        return 'name';
    }

    /** Dit où les pointages sont vraiment tenus : les deux applications ont la même table. */
    public function moi(array $donnees): array
    {
        $moi = parent::moi($donnees);
        if (! $moi['company_id'] || ! class_exists(Pointeuse::class)) {
            return $moi;
        }
        $pointages = Pointeuse::query()->where('company_id', $moi['company_id'])->where('auth_date', '<=', today()->toDateString());

        return $moi + [
            'last_attendance' => $this->jour((clone $pointages)->max('auth_date')),
            'attendance_30_days' => (clone $pointages)->where('auth_date', '>=', today()->subDays(30)->toDateString())->count(),
        ];
    }

    public function ensemble(array $donnees): array
    {
        $entreprises = $this->visibles();
        $ids = (clone $entreprises)->select('id');
        $bilan = [
            'entreprises' => (clone $entreprises)->count(),
            'entreprises_actives' => (clone $entreprises)->where('is_active', 1)->count(),
            'employes_actifs' => Employee::query()->active()->whereIn('company_id', $ids)->count(),
            'conges_en_attente' => Leave::query()->whereIn('company_id', $ids)->whereIn('status', self::ETATS_CONGE['pending'])->count(),
            'en_conge_aujourdhui' => $this->congesEnCours(Leave::query()->whereIn('company_id', $ids))->count(),
        ];
        if ($this->aColonne('companies', 'subscription_end_date')) {
            $bilan['abonnements_echus'] = (clone $entreprises)->where('subscription_end_date', '<', today()->toDateString())->count();
            $bilan['echeances_30_jours'] = (clone $entreprises)->whereBetween('subscription_end_date', [today()->toDateString(), today()->addDays(30)->toDateString()])->count();
        }

        return ['data' => $bilan];
    }

    public function entreprises(array $donnees): array
    {
        $d = $this->valider($donnees, ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer']]);

        return $this->paginer($this->rechercher($this->visibles(), ['name'], $d['q'] ?? null)->orderBy('name'), $d, fn (Company $c): array => $this->resumeEntreprise($c));
    }

    public function entreprise(string $id, array $donnees): array
    {
        $c = $this->visibles()->findOrFail((int) $id);
        $actifs = Employee::query()->active()->where('company_id', $c->id);

        return ['data' => $this->resumeEntreprise($c) + [
            'responsable' => User::query()->whereKey($c->user_id)->value('name'),
            'ville' => $c->city, 'telephone' => $c->phone, 'email' => $c->email,
            'employes_actifs' => (clone $actifs)->count(),
            'conges_en_attente' => Leave::query()->where('company_id', $c->id)->whereIn('status', self::ETATS_CONGE['pending'])->count(),
        ]];
    }

    public function abonnements(array $donnees): array
    {
        $d = $this->valider($donnees, ['state' => ['nullable', 'in:expired,soon,active'], 'q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer']]);
        if (! $this->aColonne('companies', 'subscription_end_date')) {
            throw new Refus("{$this->application['titre']} ne tient pas d’échéance d’abonnement par entreprise.", 404);
        }
        $requete = $this->rechercher($this->visibles(), ['name'], $d['q'] ?? null);
        $jour = today()->toDateString();
        match ($d['state'] ?? null) {
            'expired' => $requete->where('subscription_end_date', '<', $jour),
            'soon' => $requete->whereBetween('subscription_end_date', [$jour, today()->addDays(30)->toDateString()]),
            'active' => $requete->where('subscription_status', 'active')->where(fn (Builder $r) => $r->whereNull('subscription_end_date')->orWhere('subscription_end_date', '>=', $jour)),
            default => null,
        };

        return $this->paginer($requete->orderByRaw('subscription_end_date IS NULL, subscription_end_date')->orderBy('name'), $d, fn (Company $c): array => $this->resumeEntreprise($c));
    }

    public function chiffres(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['year' => ['nullable', 'integer', 'between:2000,2100'], 'month' => ['nullable', 'integer', 'between:1,12']]);
        $annee = $d['year'] ?? (isset($d['month']) ? today()->year : null);

        return $this->lire($this->appeler([DashboardApiController::class, 'getKpis'], 'GET', ['company_id' => $entreprise, 'exercice_id' => $annee, 'month' => $d['month'] ?? null]));
    }

    public function employes(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['q' => ['nullable', 'string', 'max:100'], 'active' => ['nullable', 'in:0,1'], 'page' => ['nullable', 'integer']]);
        $requete = $this->rechercher(Employee::query()->where('company_id', $entreprise)->with(['department', 'designation']), ['name', 'email', 'phone'], $d['q'] ?? null);
        if (isset($d['active'])) {
            (int) $d['active'] === 0 ? $requete->where('is_active', 0) : $requete->where('is_active', '!=', 0);
        }

        return $this->paginer($requete->orderBy('name'), $d, fn (Employee $e): array => [
            'id' => $e->id, 'name' => $e->name, 'poste' => $e->designation?->name, 'service' => $e->department?->name,
            'email' => $e->email, 'telephone' => $e->phone, 'actif' => (int) $e->getRawOriginal('is_active') !== 0, 'situation' => $e->statut_emp,
            'entree' => $this->jour($e->start_date ?: $e->company_doj), 'sortie' => $this->jour($e->end_date),
        ]) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function contrats(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['days' => ['nullable', 'integer', 'between:1,730'], 'page' => ['nullable', 'integer']]);
        $requete = Contract::query()->where('company_id', $entreprise)->with(['employee', 'type'])
            ->whereBetween('end_date', [today()->toDateString(), today()->addDays((int) ($d['days'] ?? 60))->toDateString()])->orderBy('end_date');

        return $this->paginer($requete, $d, fn (Contract $c): array => [
            'id' => $c->id, 'employe' => $c->employee?->name, 'type' => $c->type?->name, 'debut' => $this->jour($c->start_date), 'fin' => $this->jour($c->end_date),
            'jours_restants' => (int) today()->diffInDays(Carbon::parse($c->end_date)->startOfDay(), false), 'etat' => $c->status,
        ]) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    /** Le calcul du rapport hebdomadaire de l'application quand elle l'a ; sinon {@see PointagesDuSocle}. */
    public function pointages(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $d['date'] ?? today()->toDateString();
        $calcul = class_exists(WeeklyAttendanceReportService::class) ? app(WeeklyAttendanceReportService::class) : new PointagesDuSocle;
        $rapport = $calcul->buildReportData(Company::query()->findOrFail($entreprise), $date);
        $aujourdhui = today()->toDateString();

        return [
            'data' => array_map(function (array $e) use ($aujourdhui): array {
                // Le service compte absent un jour qui n'est pas encore venu, ou pas fini.
                $jours = array_filter($e['days'], fn (array $j): bool => $j['date'] < $aujourdhui || ($j['date'] === $aujourdhui && $j['status_type'] === 'present'));
                $nombre = fn (string $type): int => count(array_filter($jours, fn (array $j): bool => $j['status_type'] === $type));

                return [
                    'name' => $e['name'],
                    'email' => $e['employee']->email,
                    'present_days' => $e['present_days'],
                    'late_days' => $e['late_days'],
                    'late_minutes' => $e['late_minutes'],
                    'justified_absences' => $nombre('justified_absence'),
                    'unjustified_absences' => $nombre('unjustified_absence'),
                    'incomplete_days' => count(array_filter($jours, fn (array $j): bool => $j['is_incomplete'] && $j['date'] < $aujourdhui)),
                    'days' => array_values(array_map(fn (array $j): array => [
                        'date' => $j['date'],
                        'status' => match ($j['status_type']) {
                            'present' => 'présent',
                            'justified_absence' => 'absence justifiée',
                            'unjustified_absence' => 'absent',
                            'holiday' => 'férié',
                            default => 'repos',
                        },
                        'arrival' => $j['arrival_time'] === '--:--' ? null : $j['arrival_time'],
                        'departure' => $j['departure_time'] === '--:--' ? null : $j['departure_time'],
                        'late_minutes' => $j['retard_minutes'],
                    ], $jours)),
                ];
            }, $rapport['employees']),
            'meta' => ['from' => $rapport['period']['start_date'], 'to' => $rapport['period']['end_date']],
            'company' => $this->libelleEntreprise($entreprise),
        ];
    }

    public function conges(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['state' => ['nullable', 'in:pending,approved,refused,current'], 'page' => ['nullable', 'integer']]);
        $requete = Leave::query()->where('company_id', $entreprise)->with(['employee', 'leaveType']);
        match ($d['state'] ?? null) {
            null => null,
            'current' => $this->congesEnCours($requete),
            default => $requete->whereIn('status', self::ETATS_CONGE[$d['state']]),
        };

        return $this->paginer($requete->orderByDesc('start_date')->orderByDesc('id'), $d, fn (Leave $l): array => $this->resumeConge($l)) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function conge(string $id, array $donnees): array
    {
        return ['data' => $this->resumeConge($this->congeVisible((int) $id))];
    }

    /** Passe par l'écran Congés de l'application, avec ses propres contrôles. */
    public function deciderConge(string $id, array $donnees): array
    {
        $d = $this->valider($donnees, ['decision' => ['required', 'in:approve,refuse'], 'comment' => ['required_if:decision,refuse', 'nullable', 'string', 'max:1000']]);
        $conge = $this->congeVisible((int) $id);
        if (! in_array($conge->status, self::ETATS_CONGE['pending'], true)) {
            throw new Refus("Cette demande est déjà traitée ({$conge->status}).", 409);
        }
        if ((int) $conge->company_id !== (int) $this->compte->company_id) {
            throw new Refus('Une demande de congé se décide avec un compte de la même entreprise : le compte relié n’en fait pas partie.', 403);
        }

        $voulu = $d['decision'] === 'approve' ? 'Approuvé' : 'Rejeté';
        // Sans commentaire, le motif écrit par l'employé reste en place.
        $this->appeler([LeavesController::class, 'changeStatus'], 'POST', ['status' => $voulu, 'leave_reason' => $d['comment'] ?? $conge->leave_reason], $conge->id);
        $conge = $this->congeVisible((int) $id);
        if ($conge->status !== $voulu) {
            throw new Refus(is_string(session('error')) ? session('error') : 'La décision n’a pas été enregistrée.', 409);
        }

        return ['data' => $this->resumeConge($conge)];
    }

    protected function ciblage(): array
    {
        return ['company_id' => ['nullable'], 'company' => ['nullable', 'string', 'max:190']];
    }

    private function congesEnCours(Builder $requete): Builder
    {
        return $requete->whereIn('status', self::ETATS_CONGE['current'])->where('start_date', '<=', today()->toDateString())->where('end_date', '>=', today()->toDateString());
    }

    private function congeVisible(int $id): Leave
    {
        return Leave::query()->whereIn('company_id', $this->visibles()->select('id'))->with(['employee', 'leaveType'])->findOrFail($id);
    }

    private function resumeEntreprise(Company $c): array
    {
        $fin = $c->subscription_end_date;

        return [
            'id' => $c->id, 'name' => $c->name, 'active' => (bool) $c->is_active, 'abonnement' => $c->subscription_status, 'expire_le' => $this->jour($fin),
            'jours_restants' => blank($fin) ? null : (int) today()->diffInDays(Carbon::parse($fin)->startOfDay(), false), 'inscrite_le' => $this->jour($c->created_at),
        ];
    }

    private function resumeConge(Leave $l): array
    {
        return [
            'id' => $l->id, 'employe' => $l->employee?->name, 'type' => $l->leaveType?->title, 'du' => $this->jour($l->start_date), 'au' => $this->jour($l->end_date),
            'jours' => is_numeric($l->total_leave_days) ? (float) $l->total_leave_days : null, 'etat' => in_array($l->status, self::ETATS_CONGE['pending'], true) ? 'En attente' : $l->status,
            'demande_le' => $this->jour($l->applied_on ?: $l->created_at), 'company' => $this->libelleEntreprise((int) $l->company_id),
        ];
    }
}

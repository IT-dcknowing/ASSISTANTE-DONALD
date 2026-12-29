<?php

namespace Donalde\Suite;

use App\Models\Company;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Employees\Models\Employee;
use Modules\Leaves\Models\Leave;
use Modules\Settings\Models\WorkLocation;
use Modules\Time\Models\Pointeuse;
use Modules\Time\Models\TimeSheet;

/**
 * Pointages de la semaine pour une version sans rapport hebdomadaire. Mêmes règles
 * que l'écran « Rapports » des pointages de l'application : retard après l'heure
 * limite du lieu (8 h sans réglage), absence un jour ouvré sans pointage, moins les
 * permissions et les congés accordés. Rend la même forme que son rapport hebdomadaire.
 */
class PointagesDuSocle
{
    private const LIMITE = '08:00:00';

    /**
     * @return array{employees: list<array<string, mixed>>, period: array{start_date: string, end_date: string}}
     */
    public function buildReportData(Company $entreprise, string $date): array
    {
        $lundi = Carbon::parse($date)->startOfWeek();
        $jours = array_map(fn (int $i): string => $lundi->copy()->addDays($i)->toDateString(), range(0, max(5, min(7, (int) $entreprise->working_days_per_week)) - 1));
        [$debut, $fin] = [$jours[0], end($jours)];
        $periode = ['start_date' => $debut, 'end_date' => $fin];

        // Une entreprise qui ne pointe pas ici : personne n'est « absent ».
        if (! Pointeuse::query()->where('company_id', $entreprise->id)->whereBetween('auth_date', [$lundi->copy()->subDays(60)->toDateString(), $fin])->exists()) {
            return ['employees' => [], 'period' => $periode];
        }

        $employes = Employee::query()->where('company_id', $entreprise->id)->where('is_active', 1)->orderBy('name')->get();
        $pointages = Pointeuse::query()->where('company_id', $entreprise->id)->whereBetween('auth_date', [$debut, $fin])->orderBy('auth_time')->get()->groupBy('employee_id');
        $limites = $this->limites($entreprise->id);
        $justifiees = $this->absencesJustifiees($entreprise->id, $debut, $fin);

        return ['period' => $periode, 'employees' => $employes->map(function (Employee $employe) use ($jours, $pointages, $limites, $justifiees): array {
            $siens = $pointages->get($employe->id, collect())->groupBy(fn (Pointeuse $p): string => Carbon::parse($p->auth_date)->toDateString());
            $detail = array_map(fn (string $jour): array => $this->jour($jour, $siens->get($jour, collect()), $limites, isset($justifiees[$employe->id][$jour])), $jours);
            $presents = array_filter($detail, fn (array $j): bool => $j['status_type'] === 'present');

            return [
                'employee' => $employe,
                'name' => $employe->name,
                'present_days' => count($presents),
                'late_days' => count(array_filter($presents, fn (array $j): bool => $j['retard_minutes'] > 0)),
                'late_minutes' => array_sum(array_column($presents, 'retard_minutes')),
                'days' => $detail,
            ];
        })->all()];
    }

    /**
     * @param  Collection<int, Pointeuse>  $pointages
     * @param  array<int|string, string>  $limites
     * @return array<string, mixed>
     */
    private function jour(string $date, Collection $pointages, array $limites, bool $justifiee): array
    {
        $entree = $pointages->firstWhere('type', 'entree');
        $sortie = $pointages->where('type', 'sortie')->last();

        return [
            'date' => $date,
            'status_type' => $pointages->isNotEmpty() ? 'present' : ($justifiee ? 'justified_absence' : 'unjustified_absence'),
            'arrival_time' => $entree ? substr((string) $entree->auth_time, 0, 5) : '--:--',
            'departure_time' => $sortie ? substr((string) $sortie->auth_time, 0, 5) : '--:--',
            'retard_minutes' => $entree ? $this->retard((string) $entree->auth_time, $limites[$entree->location_id] ?? $limites['defaut']) : 0,
            'is_incomplete' => $pointages->isNotEmpty() && ($entree === null) !== ($sortie === null),
        ];
    }

    /** En minutes entamées : une arrivée à 8 h 00 min 30 s est en retard, comme dans l'application. */
    private function retard(string $heure, string $limite): int
    {
        return max(0, (int) ceil((strtotime("1970-01-01 {$heure} UTC") - strtotime("1970-01-01 {$limite} UTC")) / 60));
    }

    /**
     * @return array<int|string, string>
     */
    private function limites(int $entreprise): array
    {
        $lieux = class_exists(WorkLocation::class) && Schema::hasColumn((new WorkLocation)->getTable(), 'check_in_end')
            ? WorkLocation::query()->where('company_id', $entreprise)->orderBy('id')->get() : collect();
        $heure = fn (mixed $h): string => blank($h) ? self::LIMITE : Carbon::parse($h)->format('H:i:s');

        return ['defaut' => $heure($lieux->first()?->check_in_end)] + $lieux->mapWithKeys(fn ($l): array => [$l->id => $heure($l->check_in_end ?: $lieux->first()->check_in_end)])->all();
    }

    /**
     * @return array<int, array<string, true>>
     */
    private function absencesJustifiees(int $entreprise, string $debut, string $fin): array
    {
        $permissions = ! class_exists(TimeSheet::class) ? collect() : TimeSheet::query()->where('company_id', $entreprise)->where('statut', 'approved')->where('date', '<=', $fin)
            ->where(fn ($r) => $r->where('arrival_date', '>=', $debut)->orWhere(fn ($s) => $s->whereNull('arrival_date')->where('date', '>=', $debut)))->get()
            ->map(fn (TimeSheet $t): array => [$t->employee_id, $t->date, $t->arrival_date ?: $t->date]);
        $conges = Leave::query()->where('company_id', $entreprise)->whereIn('status', ['Approuvé', 'Approved', 'Démarré', 'Terminé'])->where('start_date', '<=', $fin)->where('end_date', '>=', $debut)->get()
            ->map(fn (Leave $l): array => [$l->employee_id, $l->start_date, $l->end_date]);

        $jours = [];
        foreach ([...$permissions, ...$conges] as [$employe, $du, $au]) {
            for ($jour = Carbon::parse(max($debut, Carbon::parse($du)->toDateString())); $jour->toDateString() <= min($fin, Carbon::parse($au)->toDateString()); $jour->addDay()) {
                $jours[$employe][$jour->toDateString()] = true;
            }
        }

        return $jours;
    }
}

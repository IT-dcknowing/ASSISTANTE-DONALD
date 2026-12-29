<?php

namespace Donalde\Suite;

use App\Models\Company;
use App\Services\PointageHorsSiteService;
use App\Services\WeeklyAttendanceReportService;
use Illuminate\Database\Eloquent\Builder;
use Modules\Time\Models\PointageHorsSite;
use RuntimeException;

/** GP Flow : les pointages, en plus de la partie commune. Aucune position GPS ne sort. */
class Gpflow extends AccesRh
{
    private const ETATS = ['pending' => 'en_attente', 'approved' => 'valide', 'refused' => 'refuse'];

    /** Même calcul que le rapport hebdomadaire de GP Flow. */
    public function pointages(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['date' => ['nullable', 'date_format:Y-m-d']]);
        $rapport = app(WeeklyAttendanceReportService::class)->buildReportData(Company::query()->findOrFail($entreprise), $d['date'] ?? today()->toDateString());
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

    public function horsSite(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['state' => ['nullable', 'in:pending,approved,refused'], 'page' => ['nullable', 'integer']]);
        $requete = $this->requeteHorsSite()->where('company_id', $entreprise)
            ->when($d['state'] ?? null, fn (Builder $r, string $etat) => $r->where('status', self::ETATS[$etat]))->orderByDesc('pointed_at');

        return $this->paginer($requete, $d, fn (PointageHorsSite $p): array => $this->resumeHorsSite($p)) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function unHorsSite(string $id, array $donnees): array
    {
        return ['data' => $this->resumeHorsSite($this->requeteHorsSite()->findOrFail((int) $id))];
    }

    public function deciderHorsSite(string $id, array $donnees): array
    {
        $d = $this->valider($donnees, ['decision' => ['required', 'in:approve,refuse'], 'comment' => ['required_if:decision,refuse', 'nullable', 'string', 'max:500']]);
        $pointage = $this->requeteHorsSite()->findOrFail((int) $id);
        $service = app(PointageHorsSiteService::class);
        if (! $service->canDecide($this->compte, $pointage)) {
            throw new Refus('Ce pointage n’est pas confié au compte relié.', 403);
        }
        try {
            $service->decide($pointage, $this->compte, $d['decision'] === 'approve', $d['comment'] ?? null);
        } catch (RuntimeException $exception) {
            // Déjà traité par quelqu'un d'autre : la phrase vient de GP Flow.
            throw new Refus(get_class($exception) === RuntimeException::class ? $exception->getMessage() : throw $exception, 409);
        }

        return $this->unHorsSite($id, []);
    }

    private function requeteHorsSite(): Builder
    {
        if (! class_exists(PointageHorsSite::class) || ! PointageHorsSite::tableExiste()) {
            throw new Refus('Les pointages hors site ne sont pas installés dans ce GP Flow.', 404);
        }

        return PointageHorsSite::query()->whereIn('company_id', $this->visibles()->select('id'))->with(['employee', 'validator', 'decidedBy']);
    }

    private function resumeHorsSite(PointageHorsSite $p): array
    {
        return [
            'id' => $p->id, 'employe' => $p->employee?->name, 'type' => $p->libelleType(), 'le' => $p->pointed_at?->format('Y-m-d H:i'), 'motif' => $p->motif,
            'etat' => $p->libelleStatut(), 'confie_a' => $p->validator?->name, 'decide_par' => $p->decidedBy?->name, 'decide_le' => $p->decided_at?->format('Y-m-d H:i'), 'commentaire' => $p->decision_comment,
        ];
    }
}

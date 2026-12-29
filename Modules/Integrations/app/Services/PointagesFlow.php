<?php

namespace Modules\Integrations\Services;

/**
 * Pointages de la semaine (arrivées, retards, absences), en lecture seule. GP-FLOW
 * fait foi, sinon RH-FLOW s'il est le seul relié ; se fixe par INTEGRATIONS_POINTAGES (gpflow | rhflow).
 */
class PointagesFlow
{
    public function __construct(private ClientFlow $flow) {}

    public function application(): string
    {
        $choisie = config('integrations.equipe.pointages');
        if (is_string($choisie) && $choisie !== '') {
            return $choisie;
        }

        return ! $this->flow->estConfiguree('gpflow') && $this->flow->estConfiguree('rhflow') ? 'rhflow' : 'gpflow';
    }

    public function estConfigure(): bool
    {
        return $this->flow->estConfiguree($this->application());
    }

    /**
     * @return list<array{nom: string, email: ?string, jours_presents: int, retards: int, minutes_retard: int, absences: int, absences_justifiees: int, incomplets: int, jours: list<array{date: string, statut: string, arrivee: ?string, depart: ?string, minutes_retard: int}>}>
     */
    public function semaine(string $jour): array
    {
        $reponse = $this->flow->executer($this->application(), 'GET', '/api/donald/attendance', ['date' => $jour]);

        $lignes = [];
        foreach ((array) ($reponse['data'] ?? []) as $ligne) {
            if (! is_array($ligne) || blank($ligne['name'] ?? null)) {
                continue;
            }

            $jours = [];
            foreach ((array) ($ligne['days'] ?? []) as $detail) {
                if (is_array($detail) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($detail['date'] ?? '')) === 1) {
                    $jours[] = [
                        'date' => (string) $detail['date'],
                        'statut' => mb_substr((string) ($detail['status'] ?? ''), 0, 40),
                        'arrivee' => $this->heure($detail['arrival'] ?? null),
                        'depart' => $this->heure($detail['departure'] ?? null),
                        'minutes_retard' => max(0, (int) ($detail['late_minutes'] ?? 0)),
                    ];
                }
            }

            $lignes[] = [
                'nom' => mb_substr(trim((string) $ligne['name']), 0, 120),
                'email' => filled($ligne['email'] ?? null) ? (string) $ligne['email'] : null,
                'jours_presents' => (int) ($ligne['present_days'] ?? 0),
                'retards' => (int) ($ligne['late_days'] ?? 0),
                'minutes_retard' => (int) ($ligne['late_minutes'] ?? 0),
                'absences' => (int) ($ligne['unjustified_absences'] ?? 0),
                'absences_justifiees' => (int) ($ligne['justified_absences'] ?? 0),
                'incomplets' => (int) ($ligne['incomplete_days'] ?? 0),
                'jours' => $jours,
            ];
        }

        return $lignes;
    }

    private function heure(mixed $valeur): ?string
    {
        return is_string($valeur) && preg_match('/^\d{2}:\d{2}/', $valeur, $m) === 1 ? $m[0] : null;
    }
}

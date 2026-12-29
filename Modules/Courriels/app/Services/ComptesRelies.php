<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Collection;
use Modules\Administration\Models\DriveGoogle;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Courriels\Enums\EtatBoite;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Support\Fournisseur;

/**
 * Les comptes du propriétaire tels qu'ils sont vraiment : une ligne par
 * adresse, avec son état et le geste attendu.
 */
class ComptesRelies
{
    public function __construct(private PlacesAgenda $places) {}

    /**
     * @return array{comptes: Collection<int, array{boite: BoiteMailConfig, etat: EtatBoite, google: bool, microsoft: bool, acces: list<array{nom: string, etat: string, badge: string}>, suggere: bool}>, autres: list<array{type: string, id: int, nom: string, adresse: string, refuse: bool}>, pret: array{google: bool, microsoft: bool}}
     */
    public function lister(): array
    {
        $boites = BoiteMailConfig::query()->get()->sortBy(fn (BoiteMailConfig $b): array => [['google' => 0, 'dck' => 1, 'microsoft' => 2][$b->fournisseur] ?? 3, $b->id])->values();
        $drives = DriveGoogle::query()->where('actif', true)->orderBy('id')->get();
        $agendas = $this->places->etat();

        $comptes = $boites->map(function (BoiteMailConfig $boite) use ($drives, $agendas): array {
            $google = $boite->fournisseur === Fournisseur::GOOGLE;
            $drive = $drives->first(fn (DriveGoogle $d): bool => Fournisseur::memeAdresse((string) $d->email, $boite->identifiant));
            $agenda = collect($agendas)->first(fn (array $a): bool => $a['adresse'] !== null && Fournisseur::memeAdresse($a['adresse'], $boite->identifiant));

            return [
                'boite' => $boite,
                'etat' => $boite->etat(),
                'google' => $google,
                'microsoft' => $boite->fournisseur === Fournisseur::MICROSOFT,
                'acces' => $google ? [
                    ['nom' => 'Mails', ...$this->pastille($boite->aUnAcces(), $boite->acces_refuse)],
                    ['nom' => 'Agenda', ...$this->pastille($agenda !== null, $agenda['refusee'] ?? false)],
                    ['nom' => 'Drive', ...$this->pastille($drive !== null, (bool) $drive?->acces_refuse)],
                ] : [],
                // Serveur deviné d'après l'adresse, pas encore confirmé par une connexion réussie.
                'suggere' => ! $boite->aUnAcces() && $boite->derniere_releve_at === null,
            ];
        });

        $reliee = fn (?string $adresse): bool => $adresse !== null && $boites->contains(fn (BoiteMailConfig $b): bool => $b->fournisseur === Fournisseur::GOOGLE && Fournisseur::memeAdresse($b->identifiant, $adresse));
        $autres = [];
        foreach ($agendas as $place => $agenda) {
            if ($agenda['occupee'] && ! $reliee($agenda['adresse'])) {
                $autres[] = ['type' => 'agenda', 'id' => $place, 'nom' => 'Google Agenda', 'adresse' => $agenda['adresse'] ?? 'Compte pas encore identifié', 'refuse' => $agenda['refusee']];
            }
        }
        foreach ($drives as $drive) {
            if (! $reliee($drive->email)) {
                $autres[] = ['type' => 'drive', 'id' => $drive->id, 'nom' => 'Google Drive', 'adresse' => $drive->email ?: $drive->libelle, 'refuse' => $drive->acces_refuse];
            }
        }

        return [
            'comptes' => $comptes,
            'autres' => $autres,
            'pret' => [
                'google' => filled(config('agenda.google.client_id')) && filled(config('agenda.google.client_secret')),
                'microsoft' => filled(config('courriels.microsoft.client_id')) && filled(config('courriels.microsoft.client_secret')),
            ],
        ];
    }

    /**
     * @return array{etat: string, badge: string}
     */
    private function pastille(bool $relie, bool $refuse): array
    {
        return match (true) {
            ! $relie => ['etat' => 'non relié', 'badge' => ''],
            $refuse => ['etat' => 'à reconnecter', 'badge' => 'b-alerte'],
            default => ['etat' => 'relié', 'badge' => 'b-ok'],
        };
    }
}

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
     * @return array{comptes: Collection<int, array{boite: BoiteMailConfig, etat: EtatBoite, detail: string, google: bool, microsoft: bool, acces: list<array{nom: string, etat: string, badge: string}>, suggere: bool}>, autres: list<array{type: string, id: int, nom: string, adresse: string, refuse: bool, depuis: string}>, pret: bool}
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

            $etat = $boite->etat();
            $detail = $boite->etatEnClair().($etat->attendLEquipeTechnique() ? ' Rien à faire de votre côté pour le moment.' : '');
            $coupes = $google && $etat === EtatBoite::Connectee ? array_keys(array_filter(['l’agenda' => $agenda['refusee'] ?? false, 'le Drive' => (bool) $drive?->acces_refuse])) : [];
            if ($coupes !== []) {
                [$etat, $detail] = [EtatBoite::AReconnecter, 'Les mails arrivent, mais Google a coupé '.implode(' et ', $coupes).'.'];
            }

            return [
                'boite' => $boite,
                'etat' => $etat,
                'detail' => $detail,
                'google' => $google,
                'microsoft' => $boite->fournisseur === Fournisseur::MICROSOFT,
                'acces' => $google ? [
                    ['nom' => 'Mails', ...$this->pastille($boite->aUnAcces(), $boite->acces_refuse)],
                    ['nom' => 'Agenda', ...$this->pastille($agenda !== null, $agenda['refusee'] ?? false)],
                    ['nom' => 'Drive', ...$this->pastille($drive !== null, (bool) $drive?->acces_refuse)],
                ] : [],
                // Serveur deviné d'après l'adresse, pas encore confirmé par une connexion réussie.
                'suggere' => ! $boite->aUnAcces() && $boite->derniere_releve_at === null && in_array($boite->serveur, Fournisseur::serveursProbables($boite->identifiant), true),
            ];
        });

        $reliee = fn (?string $adresse): bool => $adresse !== null && $boites->contains(fn (BoiteMailConfig $b): bool => $b->fournisseur === Fournisseur::GOOGLE && Fournisseur::memeAdresse($b->identifiant, $adresse));
        $autres = [];
        foreach ($agendas as $place => $agenda) {
            if ($agenda['occupee'] && ! $reliee($agenda['adresse'])) {
                $autres[] = ['type' => 'agenda', 'id' => $place, 'nom' => 'Google Agenda', 'adresse' => $agenda['adresse'] ?? 'Compte pas encore identifié', 'refuse' => $agenda['refusee'], 'depuis' => sha1((string) config('agenda.google.refresh_token'.($place === 2 ? '_2' : '')))];
            }
        }
        foreach ($drives as $drive) {
            if (! $reliee($drive->email)) {
                $autres[] = ['type' => 'drive', 'id' => $drive->id, 'nom' => 'Google Drive', 'adresse' => $drive->email ?: $drive->libelle, 'refuse' => $drive->acces_refuse, 'depuis' => sha1((string) $drive->refresh_token)];
            }
        }

        return [
            'comptes' => $comptes,
            'autres' => $autres,
            'pret' => Fournisseur::estRegle(Fournisseur::GOOGLE),
        ];
    }

    /**
     * Comptes dont l'accès vient d'être refusé : une entrée par compte, même quand mails, agenda et Drive
     * tombent ensemble, avec le lien qui ouvre directement la reconnexion de ce compte-là.
     *
     * @return list<array{cle: string, adresse: string, chez: string, acces: list<string>, detail: string, lien: string, boite: ?BoiteMailConfig}>
     */
    public function coupures(): array
    {
        ['comptes' => $comptes, 'autres' => $autres] = $this->lister();
        $coupures = [];

        foreach ($comptes as $compte) {
            $boite = $compte['boite'];
            if ($compte['etat'] !== EtatBoite::AReconnecter || ! $boite->actif) {
                continue;
            }
            $refuses = $compte['google'] ? array_column(array_filter($compte['acces'], fn (array $a): bool => $a['etat'] === 'à reconnecter'), 'nom') : ['Mails'];
            $coupures[] = [
                // La clé suit l'accès : une nouvelle coupure, après reconnexion, est de nouveau signalée.
                'cle' => "boite:{$boite->id}:coupee:".substr(sha1($boite->oauth_refresh_token ?? $boite->mot_de_passe ?? ''), 0, 16),
                'adresse' => $boite->identifiant,
                'chez' => $boite->fournisseur === Fournisseur::MOT_DE_PASSE ? 'Le serveur' : Fournisseur::libelle($boite->fournisseur),
                'acces' => $refuses,
                'detail' => $compte['detail'],
                'lien' => route('core.mes-connexions.reconnecter', ['compte', $boite->id]),
                'boite' => $boite,
            ];
        }

        foreach ($autres as $acces) {
            if ($acces['refuse']) {
                $coupures[] = [
                    'cle' => "google:{$acces['type']}:{$acces['id']}:".substr(sha1($acces['adresse'].$acces['depuis']), 0, 16),
                    'adresse' => $acces['adresse'],
                    'chez' => 'Google',
                    'acces' => [$acces['type'] === 'agenda' ? 'Agenda' : 'Drive'],
                    'detail' => 'Google n’accepte plus l’autorisation de ce compte.',
                    'lien' => route('core.mes-connexions.reconnecter', [$acces['type'], $acces['id']]),
                    'boite' => null,
                ];
            }
        }

        return $coupures;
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

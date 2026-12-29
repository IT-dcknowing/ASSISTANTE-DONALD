<?php

namespace Modules\Courriels\Services;

use Illuminate\Http\Client\ConnectionException;
use Modules\Administration\Models\DriveGoogle;
use Modules\Agenda\Services\ComptesGoogle;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Support\Configuration;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Integrations\Services\ClientGoogleDrive;
use Throwable;

/**
 * Ouvre vraiment chaque boîte, agenda et Drive relié, et note ce qui ne marche plus. Ne lit aucun message.
 */
class ControleConnexions
{
    public function __construct(
        private Boites $boites,
        private AccesOAuth $acces,
        private PlacesAgenda $places,
        private ClientGoogleDrive $drives,
    ) {}

    /**
     * @return list<array{quoi: string, adresse: string, ok: ?bool, detail: string}> ok null : pas encore relié, configuration pas terminée
     */
    public function controler(): array
    {
        return [...$this->boites(), ...$this->agendas(), ...$this->drives()];
    }

    /**
     * @return list<array{quoi: string, adresse: string, ok: ?bool, detail: string}>
     */
    private function boites(): array
    {
        return BoiteMailConfig::query()->orderBy('id')->get()->map(function (BoiteMailConfig $boite): array {
            $ligne = ['quoi' => 'Mails', 'adresse' => $boite->identifiant, 'ok' => null, 'detail' => $this->detail($boite)];
            if ($boite->en_attente || ! $boite->aUnAcces() || (! $boite->actif && ! $boite->acces_refuse)) {
                return $ligne;
            }

            $this->acces->oublier($boite);
            try {
                $this->boites->essayer($boite->versConfigImap());
            } catch (Throwable $exception) {
                $boite->noterEchec($exception->getMessage(), $exception instanceof AccesRefuse);

                // Jamais ouverte jusqu'ici : à finir de configurer, pas en panne.
                return [...$ligne, 'ok' => $boite->estInachevee() ? null : false, 'detail' => $this->detail($boite)];
            }
            $boite->noterReussite();
            $boite->forceFill(['connectee_le' => now()])->saveQuietly();

            return [...$ligne, 'ok' => true, 'detail' => $boite->etatEnClair()];
        })->all();
    }

    private function detail(BoiteMailConfig $boite): string
    {
        $etat = $boite->etat()->libelle();

        return ($etat === Configuration::PAS_TERMINEE ? $etat.'. ' : '').$boite->etatEnClair();
    }

    /**
     * @return list<array{quoi: string, adresse: string, ok: ?bool, detail: string}>
     */
    private function agendas(): array
    {
        $joignables = [];
        $comptes = new ComptesGoogle(config('agenda.google'));
        foreach ($comptes->relies() as $place) {
            $comptes->oublier($place);
            $joignables[$place] = rescue(fn (): bool => $comptes->jeton($place) !== '', false, report: false);
        }
        $this->places->identifier();

        $lignes = [];
        foreach ($this->places->etat() as $place => $etat) {
            if ($etat['occupee']) {
                $lignes[] = [
                    'quoi' => 'Agenda', 'adresse' => $etat['adresse'] ?? "compte inconnu (place {$place})", 'ok' => $joignables[$place] ?? false,
                    'detail' => match (true) {
                        $etat['refusee'] => 'Google n’accepte plus l’autorisation : à reconnecter.',
                        ! ($joignables[$place] ?? false) => 'Google n’a pas donné d’accès pour le moment.',
                        default => 'Relié.',
                    },
                ];
            }
        }

        return $lignes;
    }

    /**
     * @return list<array{quoi: string, adresse: string, ok: ?bool, detail: string}>
     */
    public function drives(): array
    {
        return DriveGoogle::query()->where('actif', true)->orderBy('id')->get()->map(function (DriveGoogle $drive): array {
            $ligne = ['quoi' => 'Drive', 'adresse' => $drive->email ?: $drive->libelle];
            try {
                $this->drives->oublierJeton($drive);
                $this->drives->obtenirJeton($drive);
            } catch (Throwable $exception) {
                return [...$ligne, 'ok' => false, 'detail' => $exception instanceof ConnectionException ? 'Google ne répond pas pour le moment.' : $exception->getMessage()];
            }

            return [...$ligne, 'ok' => true, 'detail' => 'Relié.'];
        })->all();
    }
}

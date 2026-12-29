<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Exceptions\ServeurInjoignable;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Support\Fournisseur;
use RuntimeException;

/**
 * Relie une boîte préparée, après un essai réel : un mot de passe n'est gardé
 * que si le serveur l'a accepté, et une boîte qui marchait n'est pas abîmée par
 * un essai raté.
 */
class ConnexionBoite
{
    public function __construct(private Boites $boites, private AccesOAuth $acces) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function parMotDePasse(BoiteMailConfig $boite, string $motDePasse, string $serveur, int $port): array
    {
        $serveur = mb_strtolower(trim($serveur));
        $essais = [$serveur];
        if ($boite->fournisseur === Fournisseur::MOT_DE_PASSE && in_array($serveur, Fournisseur::serveursProbables($boite->identifiant), true)) {
            $essais = array_values(array_unique([$serveur, ...Fournisseur::serveursProbables($boite->identifiant)]));
        }

        $premierePanne = null;
        foreach ($essais as $essai) {
            try {
                $this->boites->essayer([...$boite->versConfigImap(), 'jeton' => null, 'serveur' => $essai, 'port' => $port, 'mot_de_passe' => $motDePasse]);
            } catch (ServeurInjoignable $exception) {
                // Mauvais nom de serveur : le mot de passe n'est pas parti, on peut essayer le suivant.
                $premierePanne ??= $exception->getMessage();

                continue;
            } catch (AccesRefuse $exception) {
                return ['ok' => false, 'message' => "{$essai} répond. ".$exception->getMessage().' Rien n’a été enregistré. Si le mot de passe est bon, cette adresse est peut-être sur un autre serveur.'];
            } catch (RuntimeException $exception) {
                return ['ok' => false, 'message' => $exception->getMessage().' Rien n’a été enregistré.'];
            }

            $this->relier($boite, ['serveur' => $essai, 'port' => $port, 'mot_de_passe' => $motDePasse, 'oauth_refresh_token' => null, 'oauth_expire_le' => null]);

            return ['ok' => true, 'message' => "« {$boite->identifiant} » est connectée. Je lis ses messages."];
        }

        return ['ok' => false, 'message' => $premierePanne.' Votre mot de passe n’a pas été envoyé. Le bon nom de serveur est dans cPanel : Comptes de messagerie, puis « Connecter des appareils » en face de l’adresse, ligne « Serveur entrant ».'];
    }

    /**
     * @param  ?Carbon  $jusquAu  fin de l'autorisation, seulement quand le fournisseur l'annonce
     * @return array{ok: bool, message: string}
     */
    public function parAutorisation(BoiteMailConfig $boite, string $autorisation, ?Carbon $jusquAu = null): array
    {
        $this->acces->oublier($boite);
        $this->relier($boite, [
            'serveur' => Fournisseur::serveur($boite->fournisseur, $boite->identifiant),
            'port' => 993,
            'oauth_refresh_token' => $autorisation,
            'mot_de_passe' => null,
            'oauth_expire_le' => $jusquAu,
        ]);

        try {
            $this->boites->essayer($boite->versConfigImap());
        } catch (RuntimeException $exception) {
            $boite->noterEchec($exception->getMessage(), $exception instanceof AccesRefuse);

            return ['ok' => false, 'message' => $exception->getMessage()];
        }

        return ['ok' => true, 'message' => "« {$boite->identifiant} » est connectée. Je lis ses messages."];
    }

    /**
     * Première lecture dès la connexion, sans faire attendre la page.
     */
    public function lireMaintenant(): void
    {
        defer(function (): void {
            set_time_limit(300);
            Artisan::call('donald:courriels:relever');
        }, 'premiere-releve');
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    private function relier(BoiteMailConfig $boite, array $valeurs): void
    {
        // Un autre serveur numérote ses messages autrement : la lecture repart du début.
        $memeServeur = $boite->serveur === $valeurs['serveur'];
        $boite->fill([...$valeurs, 'actif' => true, 'en_attente' => false, 'connectee_le' => now(), ...($memeServeur ? [] : ['dernier_uid' => null])])->save();
        $boite->noterReussite();
        AuditLog::noter('courriels.boite_connectee', $boite, ['identifiant' => $boite->identifiant]);
    }
}

<?php

namespace Modules\Courriels\Services;

use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Models\BoiteMailConfig;

/**
 * Ouvre le lecteur d'une boîte enregistrée.
 */
class Boites
{
    public function lecteur(BoiteMailConfig $boite): BoiteMail
    {
        return $this->client($boite->versConfigImap());
    }

    /**
     * Se connecte et ouvre le dossier, sans rien lire.
     *
     * @param  array<string, mixed>  $config
     */
    public function essayer(array $config): void
    {
        $this->client($config)->verifier();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function client(array $config): ClientImap
    {
        return new ClientImap($config, (int) config('courriels.releve.taille_max', 15_000_000));
    }
}

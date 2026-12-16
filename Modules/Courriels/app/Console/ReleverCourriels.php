<?php

namespace Modules\Courriels\Console;

use Illuminate\Console\Command;
use Modules\Core\Models\Mesure;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\Releve;
use Throwable;

/**
 * Relève la boîte mail du propriétaire (lecture seule) et fait résumer les nouveaux messages.
 */
class ReleverCourriels extends Command
{
    protected $signature = 'donald:courriels:relever
        {--sans-resume : Range les messages sans les faire résumer}';

    protected $description = 'Relève les nouveaux courriels du propriétaire et les fait résumer par Donald';

    public function handle(BoiteMail $boite, Releve $releve): int
    {
        if (! $boite->estConfiguree() && ! BoiteMailConfig::query()->where('actif', true)->exists()) {
            $this->warn('Boîte mail non configurée : renseignez « Boîte mail » dans la console d’administration ou dans Mail > Boîtes.');

            return self::SUCCESS;
        }

        $debut = microtime(true);
        try {
            $nouveaux = $releve->releverTout();
            Mesure::noter('courriels', 'Relève IMAP', $debut);
        } catch (Throwable $exception) {
            Mesure::noter('courriels', 'Relève IMAP', $debut, false);
            report($exception);
            $this->error('Relève impossible : '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("{$nouveaux} nouveau(x) courriel(s).");

        if (! $this->option('sans-resume')) {
            $this->info($releve->resumerEnAttente().' courriel(s) passé(s) au résumé.');
        }

        return self::SUCCESS;
    }
}

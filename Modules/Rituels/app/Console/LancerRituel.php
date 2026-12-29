<?php

namespace Modules\Rituels\Console;

use Illuminate\Console\Command;
use Modules\Rituels\Services\Rituel;

class LancerRituel extends Command
{
    protected $signature = 'donalde:rituel
        {type : briefing | relance | rapport | preparation}
        {--sans-notification : Produit le rapport sans l\'envoyer}';

    protected $description = 'Produit un rituel de Donalde (briefing 7h, relances, rapport 18h30, préparation 21h)';

    public function handle(Rituel $rituel): int
    {
        $type = (string) $this->argument('type');
        if (! in_array($type, ['briefing', 'relance', 'rapport', 'preparation'], true)) {
            $this->error('Type inconnu.');

            return self::FAILURE;
        }

        $rapport = $rituel->produire($type, notifier: ! $this->option('sans-notification'));
        $this->line($rapport->enTexte());

        return self::SUCCESS;
    }
}

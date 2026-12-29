<?php

namespace Modules\Taches\Console;

use Illuminate\Console\Command;
use Modules\Taches\Services\PlanDuJour;

class PlanifierJournee extends Command
{
    protected $signature = 'donald:planifier';

    protected $description = 'Place les tâches importantes du jour dans les trous de l’agenda et ajuste le plan';

    public function handle(PlanDuJour $plan): int
    {
        $plan->ajuster();
        foreach ($plan->creneaux() as $creneau) {
            $this->line($creneau['debut']->format('H\hi').'–'.$creneau['fin']->format('H\hi').' · '.$creneau['tache']->titre);
        }

        return self::SUCCESS;
    }
}

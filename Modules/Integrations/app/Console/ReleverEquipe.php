<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Modules\Integrations\Services\SuiviEquipe;
use Throwable;

class ReleverEquipe extends Command
{
    protected $signature = 'donalde:equipe';

    protected $description = 'Relève les tâches et pointages de l’équipe, et envoie le rapport hebdomadaire à l’heure réglée';

    public function handle(SuiviEquipe $suivi): int
    {
        if (! $suivi->estConfigure()) {
            $this->info('TASKFLOW n’est pas connecté : rien à relever.');

            return self::SUCCESS;
        }

        try {
            $rapport = $suivi->relever();
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Relève impossible : '.($suivi->panne()['raison'] ?? 'erreur inconnue').'.');

            return self::FAILURE;
        }

        $this->info(count($rapport->donnees['employes']).' collaborateur(s) relevé(s).');
        if ($suivi->envoyerSiDu($rapport)) {
            $this->info('Rapport de la semaine envoyé.');
        }

        return self::SUCCESS;
    }
}

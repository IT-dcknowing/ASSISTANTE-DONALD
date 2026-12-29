<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\LiaisonSuite;
use Modules\Integrations\Services\LiaisonTaskFlow;
use Modules\Integrations\Services\TachesDesDeuxCotes;
use Throwable;

class EchangerTaches extends Command
{
    protected $signature = 'donalde:taches-taskflow {--maintenant : Lit aussi les changements faits dans TASKFLOW}';

    protected $description = 'Envoie dans TASKFLOW les tâches en attente et reprend les changements faits là-bas';

    public function handle(TachesDesDeuxCotes $deuxCotes, LiaisonTaskFlow $liaison): int
    {
        if (app(TaskFlow::class)->estConfigure() && $liaison->estAttendu()) {
            $liaison->controler();
        }

        // Vérifications demandées depuis la console, quand le site ne peut pas lancer un programme.
        app(LiaisonSuite::class)->controlerAttendues();

        if (! $deuxCotes->peutEcrire()) {
            $this->info('TaskFlow : configuration pas terminée. Les tâches attendent dans Donalde.');

            return self::SUCCESS;
        }

        $envoyees = $deuxCotes->envoyerEnAttente();
        $this->info("{$envoyees} tâche(s) envoyée(s).");

        $enJournee = now()->hour >= 6 && now()->hour < 22;
        if (! $this->option('maintenant') && ! ($enJournee && Cache::add('taskflow.lecture', true, now()->addMinutes(10)))) {
            return self::SUCCESS;
        }

        try {
            $this->info($deuxCotes->recevoir().' tâche(s) mise(s) à jour depuis TaskFlow.');
        } catch (Throwable $exception) {
            report($exception);
            // La console montre la panne au lieu d'un ancien « relié ».
            $liaison->controler();
            $this->error('Lecture impossible, nouvel essai dans dix minutes.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

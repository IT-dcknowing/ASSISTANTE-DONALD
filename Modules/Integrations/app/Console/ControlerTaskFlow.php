<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\BaseFlow;
use Modules\Integrations\Services\LectureFlowImpossible;
use Modules\Integrations\Services\TaskFlowBase;
use Throwable;

class ControlerTaskFlow extends Command
{
    protected $signature = 'donalde:taskflow';

    protected $description = 'Contrôle la liaison avec TASKFLOW, sans rien modifier ni afficher de secret';

    public function handle(TaskFlow $taskFlow, BaseFlow $base): int
    {
        if (! $taskFlow->estConfigure()) {
            $this->error('TASKFLOW n’est pas relié. Lignes attendues dans .env : TASKFLOW_COMPTE_ID, TASKFLOW_DB_DATABASE, TASKFLOW_DB_USERNAME et TASKFLOW_DB_PASSWORD.');
            $this->line('Si elles y sont déjà : php artisan optimize:clear, puis relancez ce contrôle.');

            return self::FAILURE;
        }

        try {
            if ($taskFlow instanceof TaskFlowBase) {
                $this->line('Liaison : lecture directe de la base, en lecture seule.');
                $this->line("Compte relié : {$taskFlow->nomDuCompte()}.");
            } else {
                $this->line('Liaison : accès complet installé dans TASKFLOW.');
            }

            $actifs = count(array_filter($taskFlow->employes(), fn (array $e): bool => $e['actif']));
            $aujourdhui = today()->toDateString();
            $ouvertes = count(array_filter($taskFlow->tachesDeLaPeriode($aujourdhui, $aujourdhui)['taches'], fn (array $t): bool => $t['statut'] !== 'done'));
            $this->line("Employés actifs : {$actifs}. Tâches ouvertes : {$ouvertes}.");

            if ($taskFlow instanceof TaskFlowBase) {
                $this->droits($base);
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Contrôle échoué : '.($exception instanceof LectureFlowImpossible ? $exception->getMessage() : 'TASKFLOW ne répond pas comme prévu, le détail est dans storage/logs').'.');

            return self::FAILURE;
        }

        $this->info('La liaison marche.');

        return self::SUCCESS;
    }

    private function droits(BaseFlow $base): void
    {
        $enTrop = $base->droitsEnTrop('taskflow');
        if ($enTrop !== []) {
            $this->warn('ATTENTION : ce compte MySQL peut faire plus que lire ('.implode(', ', array_slice($enTrop, 0, 6)).'). Donalde n’écrit rien, mais gardez seulement SELECT.');
        } elseif ($base->litToutLaBase('taskflow')) {
            $this->line('Droits : lecture seule, sur toute la base. Donalde ne lit que les tâches et l’équipe.');
        } else {
            $this->line('Droits : lecture seule, limitée aux informations utiles.');
        }
    }
}

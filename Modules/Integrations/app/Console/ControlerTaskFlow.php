<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\BaseFlow;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\LiaisonFlowImpossible;
use Modules\Integrations\Services\TaskFlowBase;
use Throwable;

class ControlerTaskFlow extends Command
{
    protected $signature = 'donalde:taskflow';

    protected $description = 'Contrôle la liaison avec TASKFLOW, sans rien modifier ni afficher de secret';

    public function handle(TaskFlow $taskFlow, ClientFlow $flow, BaseFlow $base): int
    {
        if (! $taskFlow->estConfigure()) {
            $this->error('TASKFLOW n’est pas relié. Lignes attendues dans le .env de Donalde : TASKFLOW_DOSSIER et TASKFLOW_COMPTE_ID.');
            $this->line('Si elles y sont déjà : php artisan optimize:clear, puis relancez ce contrôle.');

            return self::FAILURE;
        }

        try {
            $this->line('Liaison : '.match (true) {
                $taskFlow instanceof TaskFlowBase => 'lecture directe de la base, en lecture seule',
                $flow->parAdresse('taskflow') => 'accès installé dans TASKFLOW, avec son jeton',
                default => 'par le dossier de TASKFLOW, sur ce serveur',
            }.'.');

            $employes = $taskFlow->employes();
            $relie = collect($employes)->firstWhere('soi', true);
            $this->line('Compte relié : '.($relie['nom'] ?? 'inconnu').'.');
            $actifs = count(array_filter($employes, fn (array $e): bool => $e['actif']));
            $aujourdhui = today()->toDateString();
            $ouvertes = count(array_filter($taskFlow->tachesDeLaPeriode($aujourdhui, $aujourdhui)['taches'], fn (array $t): bool => $t['statut'] !== 'done'));
            $this->line("Employés actifs : {$actifs}. Tâches ouvertes : {$ouvertes}.");

            if ($taskFlow instanceof TaskFlowBase) {
                $this->droits($base);
            } else {
                $droits = array_filter((array) ($flow->executer('taskflow', 'GET', '/api/donald/capabilities')['droits'] ?? []), is_string(...));
                $this->line('Donalde peut : '.implode(', ', $droits).'.');
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Contrôle échoué : '.match (true) {
                $exception instanceof LiaisonFlowImpossible => $exception->getMessage(),
                $exception instanceof RequestException && in_array($exception->response->status(), [401, 403], true) => 'TASKFLOW refuse l’accès. Le compte relié doit être un employé actif, avec une société, et le droit « lire » doit être accordé',
                default => 'TASKFLOW ne répond pas comme prévu, le détail est dans storage/logs',
            }.'.');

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

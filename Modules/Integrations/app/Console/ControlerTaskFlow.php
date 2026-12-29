<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\BaseFlow;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\DossierTaskFlow;
use Modules\Integrations\Services\FichierEnv;
use Modules\Integrations\Services\LiaisonFlowImpossible;
use Modules\Integrations\Services\LiaisonTaskFlow;
use Modules\Integrations\Services\TaskFlowBase;
use Symfony\Component\Console\Question\ConfirmationQuestion;

class ControlerTaskFlow extends Command
{
    protected $signature = 'donalde:taskflow
        {numero? : Numéro du propriétaire dans TASKFLOW ; donné, il relie TASKFLOW}
        {--adresse= : Adresse de TASKFLOW (https://…)}
        {--dossier= : Dossier de TASKFLOW, si Donalde ne le trouve pas}';

    protected $description = 'Contrôle la liaison avec TASKFLOW, ou la met en place avec le numéro du propriétaire. N’affiche aucun secret et ne change rien dans TASKFLOW';

    public function handle(LiaisonTaskFlow $liaison, DossierTaskFlow $dossiers, FichierEnv $env, ClientFlow $flow, BaseFlow $base): int
    {
        $numero = $this->argument('numero');
        if ($numero !== null) {
            return $this->relier((string) $numero, $liaison, $dossiers, $env, $flow);
        }

        if (! app(TaskFlow::class)->estConfigure()) {
            $this->error('TASKFLOW : configuration pas terminée. Il manque TASKFLOW_DOSSIER et TASKFLOW_COMPTE_ID dans le .env de Donalde.');
            $this->line('Donalde peut les poser lui-même : php artisan donalde:taskflow NUMERO --adresse=https://…');
            $this->line('NUMERO : le numéro du propriétaire dans TASKFLOW. Si les lignes y sont déjà : php artisan optimize:clear.');

            return self::FAILURE;
        }

        return $this->montrer($liaison->controler(), $base);
    }

    private function relier(string $numero, LiaisonTaskFlow $liaison, DossierTaskFlow $dossiers, FichierEnv $env, ClientFlow $flow): int
    {
        if (preg_match('/^[1-9]\d{0,9}$/', $numero) !== 1) {
            $this->error('Le numéro doit être un nombre, par exemple : php artisan donalde:taskflow 25');

            return self::FAILURE;
        }
        $adresse = rtrim((string) ($this->option('adresse') ?: config('integrations.ponts.taskflow.adresse') ?: config('integrations.applications.taskflow.url')), '/');
        if ($adresse !== '' && (! str_starts_with($adresse, 'https://') || filter_var($adresse, FILTER_VALIDATE_URL) === false)) {
            $this->error('L’adresse doit commencer par https://');

            return self::FAILURE;
        }
        if ($flow->parAdresse('taskflow')) {
            $this->error('Un jeton TASKFLOW est enregistré dans la console et passe avant. Effacez-le (Connexions, Suite Flow, TASKFLOW, Délier), puis relancez.');

            return self::FAILURE;
        }

        $dossier = $this->dossier($dossiers, $adresse);
        if ($dossier === null) {
            return self::FAILURE;
        }

        // Essai avec ces valeurs avant d'écrire quoi que ce soit.
        config([
            'integrations.ponts.taskflow.dossier' => $dossier,
            'integrations.ponts.taskflow.compte' => (int) $numero,
            'integrations.ponts.taskflow.adresse' => $adresse ?: null,
            'integrations.ponts.taskflow.php' => config('integrations.ponts.taskflow.php') ?: PHP_BINARY,
        ]);
        $resultat = $liaison->controler();
        if (! $resultat['ok'] || blank($resultat['nom'])) {
            $this->error('Rien n’a été écrit. '.ucfirst($resultat['message'] ?: 'le nom de ce compte n’a pas pu être lu').'.');

            return self::FAILURE;
        }

        $this->line("Le numéro {$numero} dans TASKFLOW est : {$resultat['nom']}.");
        if (! $this->accord('Est-ce bien le propriétaire de Donalde ? Donalde agira en son nom')) {
            $this->warn('Rien n’a été écrit.');

            return self::FAILURE;
        }

        try {
            $env->poser([
                'TASKFLOW_DOSSIER' => $dossier,
                'TASKFLOW_COMPTE_ID' => $numero,
                'TASKFLOW_DROITS' => (string) config('integrations.ponts.taskflow.droits'),
                'TASKFLOW_ADRESSE' => $adresse,
                'TASKFLOW_PHP' => (string) config('integrations.ponts.taskflow.php'),
            ], 'TASKFLOW, relié par php artisan donalde:taskflow');
        } catch (LiaisonFlowImpossible $exception) {
            $this->error('TASKFLOW répond, mais '.$exception->getMessage().'. Ajoutez ces lignes vous-même dans le .env de Donalde :');
            $this->line("TASKFLOW_DOSSIER=\"{$dossier}\"\nTASKFLOW_COMPTE_ID={$numero}\nTASKFLOW_ADRESSE={$adresse}\nTASKFLOW_PHP=\"".config('integrations.ponts.taskflow.php').'"');

            return self::FAILURE;
        }

        $this->info('Réglages écrits dans le .env de Donalde. Rien n’a changé dans TASKFLOW.');
        if ($this->laravel->configurationIsCached()) {
            $this->callSilently('config:cache');
        }
        $this->callSilently('queue:restart');

        return $this->montrer($resultat);
    }

    private function dossier(DossierTaskFlow $dossiers, string $adresse): ?string
    {
        $donne = $this->option('dossier');
        if (is_string($donne) && $donne !== '') {
            $reel = realpath($donne);
            if ($reel === false || ! DossierTaskFlow::estTaskFlow($reel)) {
                $this->error('Ce dossier n’est pas celui de TASKFLOW. C’est celui qui contient le fichier artisan de TASKFLOW.');

                return null;
            }

            return $reel;
        }

        $this->line('Recherche du dossier de TASKFLOW sur ce serveur…');
        $trouves = $dossiers->chercher();
        $memes = array_values(array_filter($trouves, fn (array $t): bool => DossierTaskFlow::memeSite($t['adresse'], $adresse)));
        $choix = $memes !== [] ? $memes : $trouves;

        if ($choix === []) {
            $this->error('TASKFLOW n’est pas dans les dossiers que Donalde peut voir. Donnez son dossier : --dossier=/chemin/de/TASKFLOW');

            return null;
        }
        if (count($choix) > 1) {
            $this->error('Plusieurs dossiers ressemblent à TASKFLOW. Relancez avec le bon : --dossier=…');
            foreach ($choix as $t) {
                $this->line("{$t['dossier']} ({$this->adresseLisible($t['adresse'])})");
            }

            return null;
        }

        $this->line("Dossier trouvé : {$choix[0]['dossier']}");
        if ($adresse !== '' && $memes === []) {
            $this->warn("Son adresse notée est {$this->adresseLisible($choix[0]['adresse'])}, pas {$adresse}.");
            if (! $this->accord('Est-ce quand même le bon TASKFLOW ?')) {
                return null;
            }
        }

        return $choix[0]['dossier'];
    }

    /** « oui » compte autant que « yes » ; toute autre réponse vaut non. */
    private function accord(string $question): bool
    {
        return (bool) $this->output->askQuestion(new ConfirmationQuestion("{$question} (oui ou non)", false, '/^(o|oui|y|yes)$/i'));
    }

    private function adresseLisible(?string $adresse): string
    {
        return $adresse ?? 'sans adresse';
    }

    /**
     * @param  array<string, mixed>  $r
     */
    private function montrer(array $r, ?BaseFlow $base = null): int
    {
        $this->line("Liaison : {$r['voie']}.");
        if (! $r['ok']) {
            $this->error("Contrôle échoué : {$r['message']}.");

            return self::FAILURE;
        }

        $this->line('Compte relié : '.($r['nom'] ?? 'inconnu').'.');
        $this->line("Employés actifs : {$r['actifs']}. Tâches ouvertes : {$r['ouvertes']}.");
        if ($r['alerte'] !== null) {
            $this->warn("ATTENTION : {$r['alerte']}.");
        } elseif ($base !== null && app(TaskFlow::class) instanceof TaskFlowBase) {
            $this->line($base->litToutLaBase('taskflow')
                ? 'Droits : lecture seule, sur toute la base. Donalde ne lit que les tâches et l’équipe.'
                : 'Droits : lecture seule, limitée aux informations utiles.');
        } else {
            $this->line('Donalde peut : '.implode(', ', $r['droits']).'.');
        }
        $this->info('La liaison marche.');

        return self::SUCCESS;
    }
}

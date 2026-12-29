<?php

namespace Modules\Courriels\Console;

use Illuminate\Console\Command;
use Modules\Core\Services\Alertes;
use Modules\Courriels\Services\ControleConnexions;

class ControlerConnexions extends Command
{
    protected $signature = 'donalde:connexions
        {--drive : Ne contrôle que les Drive}';

    protected $description = 'Ouvre chaque boîte mail, agenda et Drive relié et dit ce qui marche, sans lire de message ni afficher de secret';

    public function handle(ControleConnexions $controle, Alertes $alertes): int
    {
        $etat = $alertes->etat();
        $this->line('Planificateur : '.match (true) {
            $etat['veille_active'] => 'il tourne (dernier passage '.$etat['dernier_passage']->diffForHumans().').',
            $etat['dernier_passage'] !== null => 'ARRÊTÉ depuis le '.$etat['dernier_passage']->translatedFormat('j F à H\hi').'. Sans lui, aucune boîte n’est lue : vérifiez la tâche cron.',
            default => 'aucun passage enregistré. Sans lui, aucune boîte n’est lue : vérifiez la tâche cron.',
        });

        $pannes = 0;
        foreach (($this->option('drive') ? $controle->drives() : $controle->controler()) as $ligne) {
            $texte = str_pad($ligne['quoi'], 7).$ligne['adresse'].' : ';
            match ($ligne['ok']) {
                true => $this->info($texte.'OK. '.$ligne['detail']),
                false => $this->error($texte.'NE MARCHE PAS. '.$ligne['detail']),
                null => $this->line($texte.$ligne['detail']),
            };
            $pannes += $ligne['ok'] === false ? 1 : 0;
        }

        return $pannes === 0 ? self::SUCCESS : self::FAILURE;
    }
}

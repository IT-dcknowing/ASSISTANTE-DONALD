<?php

namespace Modules\Courriels\Console;

use Illuminate\Console\Command;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Courriels\Services\EffacerCompte;

/**
 * Montre ce que Donalde garde d'un compte, et ne l'efface qu'avec --effacer.
 */
class EffacerBoite extends Command
{
    protected $signature = 'donalde:boites:effacer
        {adresse : Adresse du compte à effacer}
        {--effacer : Efface vraiment ; sans cette option, rien n’est touché}
        {--avec-suites : Efface aussi les tâches, rendez-vous et brouillons créés à partir de ces messages}
        {--orphelins : Efface aussi les messages laissés par des boîtes supprimées autrefois}';

    protected $description = 'Efface une boîte avec ses messages, ses documents, son agenda et son Drive (montre d’abord ce qui partira)';

    public function handle(EffacerCompte $effacement, PlacesAgenda $places): int
    {
        $adresse = mb_strtolower(trim((string) $this->argument('adresse')));
        $places->identifier();
        $apercu = $effacement->apercu($adresse);
        $orphelins = $effacement->orphelins()->count();

        $this->line("Compte : {$adresse}");
        $this->table(['Ce que Donalde en garde', 'Nombre'], [
            ['Boîtes mail', $apercu['boites']],
            ['Messages', $apercu['courriels']],
            ['  dont aussi reçus dans une autre boîte, qui y resteront', $apercu['gardes']],
            ['Documents joints', $apercu['documents']],
            ['Propositions', $apercu['propositions']],
            ['En-têtes de messages envoyés', $apercu['envoyes']],
            ['Google Drive reliés', $apercu['drives']],
            ['Google Agenda relié', $apercu['agenda'] ? 'oui' : 'non'],
            ['Rendez-vous lus dans cet agenda', $apercu['rendez_vous']],
            ['Tâches, rendez-vous et brouillons tirés de ces messages', $apercu['suites'].($this->option('avec-suites') ? '' : ' (gardés sans --avec-suites)')],
            ['Messages de boîtes déjà supprimées', $orphelins.($this->option('orphelins') ? '' : ' (gardés sans --orphelins)')],
        ]);
        foreach ($places->etat() as $place => $etat) {
            if ($etat['occupee'] && $etat['adresse'] === null) {
                $this->warn("Agenda, place {$place} : je n’ai pas pu savoir à quel compte il appartient. S’il s’agit de celui-ci, déliez-le depuis la page Connexions.");
            }
        }

        if (! $this->option('effacer')) {
            $this->info('Rien n’a été effacé. Pour effacer : ajoutez --effacer à la même commande.');

            return self::SUCCESS;
        }

        $restes = $effacement->effacer($adresse, (bool) $this->option('avec-suites'));
        if ($this->option('orphelins')) {
            $effacement->effacerOrphelins();
        }
        foreach ($restes as $reste) {
            $this->warn($reste);
        }
        $this->info('C’est effacé. Rien n’a été supprimé dans le compte lui-même. Les discussions et rapports déjà écrits, et le journal d’audit, ne sont pas modifiés.');

        return self::SUCCESS;
    }
}

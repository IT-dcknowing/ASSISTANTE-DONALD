<?php

namespace Modules\Courriels\Console;

use Illuminate\Console\Command;
use Modules\Core\Models\Mesure;
use Modules\Core\Services\Suivi;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Courriels\Services\AnciensCourriels;
use Modules\Courriels\Services\Classement;
use Modules\Courriels\Services\Releve;
use Modules\Courriels\Services\Reponses;
use Modules\Courriels\Services\Reprise;
use Modules\Courriels\Services\Tri;
use Throwable;

/**
 * Relève les boîtes du propriétaire (lecture seule), fait classer et résumer
 * les nouveaux messages, clôt ceux qui ont reçu une réponse et signale les urgences.
 */
class ReleverCourriels extends Command
{
    protected $signature = 'donald:courriels:relever
        {--sans-resume : Range les messages sans les faire lire par Claude}';

    protected $description = 'Relève les nouveaux courriels du propriétaire et les fait classer et résumer par Donalde';

    public function handle(BoiteMail $boite, Releve $releve, Tri $tri, Reponses $reponses, Suivi $suivi, Reprise $reprise, Classement $classement, AnciensCourriels $anciens): int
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

        // Les nouveaux d'abord ; le passé ensuite, avec le temps qui reste à ce passage.
        $analyses = $this->option('sans-resume') ? 0 : $tri->trierEnAttente();
        $repris = $reprise->avancer((int) config('courriels.reprise.secondes', 150));
        if ($repris > 0) {
            $this->info("{$repris} ancien(s) courriel(s) repris.");
        }
        $classement->mettreAJour();
        if (! $this->option('sans-resume')) {
            $lus = $tri->lireAnciens(tousLa: ! $reprise->avanceEncore());
            $this->info("{$analyses} courriel(s) analysé(s)".($lus > 0 ? ", {$lus} ancien(s) lu(s) par groupes" : '').'.');
        }

        $reponses->rapprocher();
        // Après le rapprochement : le résumé sait à quoi il a déjà été répondu.
        if (! $this->option('sans-resume') && $anciens->resumer() !== null) {
            $this->info('Résumé des anciens courriels écrit.');
        }
        $suivi->signaler();
        CourrielEnvoye::query()->where('envoye_le', '<', now()->subDays(90))->delete();

        return self::SUCCESS;
    }
}

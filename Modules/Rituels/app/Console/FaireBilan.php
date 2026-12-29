<?php

namespace Modules\Rituels\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Courriels\Services\Reprise;
use Modules\Rituels\Models\Bilan;
use Modules\Rituels\Services\BilanDesActions;
use Modules\Rituels\Services\BilanDuMois;
use Modules\Rituels\Services\EnvoiBilan;

/**
 * Sans mois : fait le récapitulatif du mois terminé, une fois, dans les premiers
 * jours du suivant, même si le serveur était arrêté le 1er. En cours de mois, rien
 * ne se fait tout seul : le propriétaire peut le demander quand il veut.
 */
class FaireBilan extends Command
{
    protected $signature = 'donalde:bilan {mois? : Mois à refaire, AAAA-MM (sans envoi par mail)}';

    protected $description = 'Fait le bilan du mois : tâches, plans d’action, réunions, mails et planning proposé';

    /** Jours laissés au rattrapage du bilan de fin de mois. */
    private const RATTRAPAGE = 15;

    /** Jours pendant lesquels il attend des mails du mois pas encore relus ou lus par Donalde ; ensuite il se fait sans eux, en le disant. */
    private const ATTENTE_JOURS = 3;

    public function handle(BilanDuMois $bilans, EnvoiBilan $envoi, Reprise $reprise, BilanDesActions $actions): int
    {
        if (($mois = $this->argument('mois')) !== null) {
            if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $mois) !== 1) {
                $this->error('Mois attendu sous la forme AAAA-MM.');

                return self::FAILURE;
            }
            $this->line($bilans->produire(Carbon::createFromFormat('!Y-m', $mois), Bilan::DEMANDE)->titre().' fait.');

            return self::SUCCESS;
        }

        // Une synthèse interrompue (serveur redémarré) reprend ici, une fois.
        foreach (Bilan::query()->where('fait_le', '<', now()->subMinutes(5))->where('fait_le', '>', now()->subDay())->get() as $bilan) {
            if (($bilan->contenu['redaction'] ?? null) === 'en_cours') {
                $bilans->rediger($bilan);
            }
        }

        $mois = now()->startOfMonth()->subMonth();
        if ($this->estAFaire($mois, $reprise, $actions)) {
            $bilan = $bilans->produire($mois, Bilan::FIN_DE_MOIS);
            $resultat = $envoi->adresse() !== null ? $envoi->envoyer($bilan) : null;
            $this->line($bilan->titre().' fait.'.($resultat !== null ? ' '.$resultat['message'] : ''));
        }

        return self::SUCCESS;
    }

    private function estAFaire(Carbon $mois, Reprise $reprise, BilanDesActions $actions): bool
    {
        $fin = $mois->copy()->endOfMonth();
        if (now()->day > self::RATTRAPAGE || Bilan::query()->firstWhere('mois', $mois->format('Y-m'))?->enCoursDeMois() === false) {
            return false;
        }
        if (now()->day <= self::ATTENTE_JOURS) {
            $etat = $reprise->etat();
            if (($etat['commencee'] && ! $etat['terminee']) || Reprise::aLire()->whereBetween('recu_le', [$mois, $fin])->exists()) {
                return false;
            }
        }

        return $actions->existe($mois, $fin);
    }
}

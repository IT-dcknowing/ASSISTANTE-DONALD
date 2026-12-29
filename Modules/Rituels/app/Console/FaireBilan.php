<?php

namespace Modules\Rituels\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Services\Reprise;
use Modules\Rituels\Models\Bilan;
use Modules\Rituels\Services\BilanDuMois;
use Modules\Rituels\Services\EnvoiBilan;

/**
 * Sans mois : fait ce qui manque. Le bilan du mois terminé, dans les premiers
 * jours du suivant (même si le serveur était arrêté le 1er), et un premier bilan
 * quand les anciens mails sont relus.
 */
class FaireBilan extends Command
{
    protected $signature = 'donalde:bilan {mois? : Mois à refaire, AAAA-MM (sans envoi par mail)}';

    protected $description = 'Fait le bilan du mois : mails, tâches et planning proposé';

    /** Jours laissés au rattrapage du bilan de fin de mois. */
    private const RATTRAPAGE = 15;

    /** Si des mails restent sans explication, le premier bilan ne les attend pas au-delà. */
    private const ATTENTE_JOURS = 3;

    public function handle(BilanDuMois $bilans, EnvoiBilan $envoi, Reprise $reprise): int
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

        foreach ($this->aFaire($reprise) as [$mois, $origine]) {
            $bilan = $bilans->produire($mois, $origine);
            $resultat = $envoi->adresse() !== null ? $envoi->envoyer($bilan) : null;
            $this->line($bilan->titre().' fait.'.($resultat !== null ? ' '.$resultat['message'] : ''));
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: Carbon, 1: string}>
     */
    private function aFaire(Reprise $reprise): array
    {
        $etat = $reprise->etat();
        if ($etat['commencee'] && ! $etat['terminee']) {
            return [];
        }
        if ($etat['a_expliquer'] > 0 && Reprise::termineeDepuis()?->gt(now()->subDays(self::ATTENTE_JOURS)) === true) {
            return [];
        }

        $aFaire = [];
        $precedent = now()->startOfMonth()->subMonth();
        if (now()->day <= self::RATTRAPAGE && $this->aDesMails($precedent)) {
            $bilan = Bilan::query()->firstWhere('mois', $precedent->format('Y-m'));
            if ($bilan === null || $bilan->enCoursDeMois()) {
                $aFaire[] = [$precedent, Bilan::FIN_DE_MOIS];
            }
        }
        if ($aFaire === [] && $etat['commencee'] && Bilan::query()->doesntExist() && $this->aDesMails(now()->startOfMonth())) {
            $aFaire[] = [now()->startOfMonth(), Bilan::PREMIER];
        }

        return $aFaire;
    }

    private function aDesMails(Carbon $mois): bool
    {
        return Courriel::query()->whereBetween('recu_le', [$mois, $mois->copy()->endOfMonth()])->exists();
    }
}

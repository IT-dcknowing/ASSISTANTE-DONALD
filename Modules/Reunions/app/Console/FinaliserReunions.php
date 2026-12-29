<?php

namespace Modules\Reunions\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Reunions\Contracts\RedacteurRapport;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Jobs\GenererRapport;
use Modules\Reunions\Models\Reunion;

/**
 * Vérification des réunions, chaque minute : rédige les comptes rendus restés en
 * attente (file d'attente arrêtée, moteur rebranché depuis). Sans réunion en
 * attente, elle ne fait qu'une lecture en base ; une même réunion n'est
 * retentée que toutes les cinq minutes, pour ne pas multiplier les appels à Claude.
 */
class FinaliserReunions extends Command
{
    /** Laisse d'abord sa chance à la file d'attente. */
    private const APRES_LA_FIN_MINUTES = 2;

    private const ENTRE_DEUX_ESSAIS_MINUTES = 5;

    private const PAR_PASSAGE = 3;

    protected $signature = 'donald:reunions:finaliser';

    protected $description = 'Rédige les comptes rendus de réunion restés en attente';

    public function handle(RedacteurRapport $redacteur): int
    {
        $reunions = Reunion::query()
            ->where(fn ($q) => $q
                ->where(fn ($r) => $r->where('statut', StatutReunion::Redaction)->where('fin_at', '<=', now()->subMinutes(self::APRES_LA_FIN_MINUTES)))
                ->when($redacteur->estDisponible(), fn ($r) => $r->orWhere('statut', StatutReunion::EnAttenteMoteur)))
            ->orderBy('fin_at')
            ->get()
            ->lazy()
            ->filter(fn (Reunion $r): bool => Cache::add('reunion-essai-'.$r->id, true, now()->addMinutes(self::ENTRE_DEUX_ESSAIS_MINUTES)))
            ->take(self::PAR_PASSAGE);

        foreach ($reunions as $reunion) {
            $reunion->update(['statut' => StatutReunion::Redaction]);
            GenererRapport::dispatchSync($reunion->id);
            $this->info("{$reunion->titre} : {$reunion->fresh()?->statut->libelle()}");
        }

        return self::SUCCESS;
    }
}

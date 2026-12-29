<?php

namespace Modules\Administration\Console;

use Illuminate\Console\Command;
use Modules\Administration\Services\MemoireDeBase;
use RuntimeException;

/**
 * Charge ou met à jour la mémoire de base à partir du cahier des charges.
 * Lancée aussi après chaque « php artisan migrate ».
 */
class ChargerMemoireDeBase extends Command
{
    protected $signature = 'donalde:memoire:charger';

    protected $description = 'Charge la mémoire de base de Donalde depuis le cahier des charges, sans toucher à ce que le propriétaire a corrigé';

    public function handle(MemoireDeBase $memoire): int
    {
        try {
            $bilan = $memoire->charger();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Mémoire de base : {$bilan['creees']} ajoutée(s), {$bilan['mises_a_jour']} mise(s) à jour, {$bilan['inchangees']} déjà à jour, {$bilan['retirees']} retirée(s).");
        foreach ($bilan['corrigees'] as $titre) {
            $this->line("Gardée telle que corrigée dans l’application : {$titre}");
        }
        foreach ($bilan['supprimees'] as $titre) {
            $this->line("Pas remise, car supprimée dans l’application : {$titre}");
        }
        foreach ($bilan['introuvables'] as $partie) {
            $this->warn("Introuvable dans le document, rien de changé pour ce passage : {$partie}");
        }

        return self::SUCCESS;
    }
}

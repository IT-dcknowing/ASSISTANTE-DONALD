<?php

namespace Modules\Agenda\Console;

use Illuminate\Console\Command;
use Modules\Agenda\Services\LectureGoogle;

class LireGoogleAgenda extends Command
{
    protected $signature = 'donald:agenda:lire';

    protected $description = 'Reprend dans Donalde les rendez-vous saisis dans Google Agenda';

    public function handle(LectureGoogle $lecture): int
    {
        if (! $lecture->estPossible()) {
            $this->info('Google Agenda n’est pas relié.');

            return self::SUCCESS;
        }

        $bilan = $lecture->lire();
        $this->info("{$bilan['ajoutes']} ajouté(s), {$bilan['modifies']} modifié(s), {$bilan['retires']} retiré(s).");

        return self::SUCCESS;
    }
}

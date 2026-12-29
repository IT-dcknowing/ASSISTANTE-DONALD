<?php

namespace Modules\Documents\Console;

use Illuminate\Console\Command;
use Modules\Documents\Services\LectureDrive;
use Modules\Documents\Services\Rangement;

/**
 * Range les documents déjà là et rattrape ce qui a changé. Un document déplacé à la main ne bouge pas.
 */
class RangerDocuments extends Command
{
    protected $signature = 'donalde:documents:ranger';

    protected $description = 'Range tous les documents (mails, discussions, travaux) par client, organisme et date, sans copie';

    public function handle(Rangement $rangement, LectureDrive $drive): int
    {
        $drive->oublierLesAnciens();
        $bilan = $rangement->toutRanger();
        $this->info("{$bilan['documents']} document(s) rangé(s), dont {$bilan['a_classer']} à classer.");

        return self::SUCCESS;
    }
}

<?php

namespace Modules\Travaux\Console;

use Illuminate\Console\Command;
use Modules\Travaux\Jobs\MenerRecherche;
use Modules\Travaux\Services\VeilleWeb;

class LancerRecherches extends Command
{
    protected $signature = 'donalde:recherches';

    protected $description = 'Lance les recherches régulières que la personne a demandées et qui sont dues';

    public function handle(VeilleWeb $veille): int
    {
        $dues = $veille->dues();
        foreach ($dues as $recherche) {
            MenerRecherche::dispatch($recherche->id);
        }
        $this->info(count($dues).' recherche(s) lancée(s).');

        return self::SUCCESS;
    }
}

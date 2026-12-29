<?php

namespace Modules\Administration\Console;

use Illuminate\Console\Command;
use Throwable;

/**
 * Tout ce qui suit la récupération du code, dans le bon ordre : le cache de
 * l'ancienne version part en premier, le nouveau est fait en dernier.
 */
class MettreAJour extends Command
{
    protected $signature = 'donalde:mise-a-jour';

    protected $description = 'Termine une mise en ligne : vide l’ancien cache, met la base à jour, charge la mémoire de base, refait le cache et relance les tâches de fond';

    /** @var array<string, array{0: string, 1: array<string, mixed>}> */
    private const ETAPES = [
        'Ancien cache vidé' => ['optimize:clear', []],
        'Base de données à jour' => ['migrate', ['--force' => true]],
        'Mémoire de base chargée' => ['donalde:memoire:charger', []],
        'Documents rangés' => ['donalde:documents:ranger', []],
        'Nouveau cache prêt' => ['optimize', []],
        'Tâches de fond relancées' => ['queue:restart', []],
    ];

    public function handle(): int
    {
        foreach (self::ETAPES as $etape => [$commande, $options]) {
            try {
                $reussie = $this->call($commande, $options) === self::SUCCESS;
            } catch (Throwable $exception) {
                report($exception);
                $this->error($exception->getMessage());
                $reussie = false;
            }

            if ($reussie) {
                $this->info("✓ {$etape}");

                continue;
            }

            // Ces deux étapes se relancent à part : elles ne doivent pas laisser le site sans cache.
            if (str_starts_with($commande, 'donalde:')) {
                $this->warn("Étape passée : « {$commande} ». La mise à jour continue ; relancez cette commande ensuite.");

                continue;
            }

            $this->error("La mise à jour s’est arrêtée à l’étape « {$commande} ». Corrigez le message ci-dessus, puis relancez : php artisan donalde:mise-a-jour");

            return self::FAILURE;
        }

        $this->info('Donalde est à jour.');

        return self::SUCCESS;
    }
}

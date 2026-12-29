<?php

namespace Modules\Travaux\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Core\Support\Outils;
use Modules\Travaux\Console\RelancerTravaux;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Outils\LancerTravail;
use Modules\Travaux\Outils\SuivreTravaux;
use Modules\Travaux\Outils\SupprimerTravail;
use Modules\Travaux\Services\AgentGere;
use Modules\Travaux\Services\ConsignesAgent;
use Modules\Travaux\Services\ReglagesAgent;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TravauxServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Travaux';

    protected string $nameLower = 'travaux';

    /** @var string[] */
    protected array $commands = [
        RelancerTravaux::class,
    ];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        // Résolution tardive : la console d'administration surcharge la configuration au démarrage.
        $this->app->bind(MoteurAgent::class, fn ($app): MoteurAgent => new AgentGere(
            [
                'cle_api' => config('assistant.claude.cle_api'),
                'modele' => (string) config('assistant.claude.modele', 'claude-opus-5-5'),
            ],
            $app->make(ConsignesAgent::class),
            $app->make(ReglagesAgent::class),
        ));
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Outils::class)->enregistrer(LancerTravail::class, SuivreTravaux::class, SupprimerTravail::class);
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command(RelancerTravaux::class)
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->runInBackground()
            ->name('donald-travaux');
    }
}

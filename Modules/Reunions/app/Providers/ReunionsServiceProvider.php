<?php

namespace Modules\Reunions\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Veilles;
use Modules\Reunions\Console\FinaliserReunions;
use Modules\Reunions\Contracts\RedacteurRapport;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Models\Reunion;
use Modules\Reunions\Outils\GererReunion;
use Modules\Reunions\Outils\LireReunions;
use Modules\Reunions\Outils\SupprimerReunion;
use Modules\Reunions\Services\RapportReunion;
use Modules\Reunions\Services\RedacteurClaude;
use Modules\Reunions\Veille\ReunionsASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ReunionsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Reunions';

    protected string $nameLower = 'reunions';

    /** @var string[] */
    protected array $commands = [
        FinaliserReunions::class,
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
        $this->app->bind(RedacteurRapport::class, fn (): RedacteurRapport => new RedacteurClaude([
            'cle_api' => config('assistant.claude.cle_api'),
            'modele' => (string) config('assistant.claude.modele', 'claude-opus-5-5'),
        ]));
        $this->app->bind(RapportReunion::class, fn ($app): RapportReunion => new RapportReunion(
            $app->make(RedacteurRapport::class),
            max(5000, (int) config('reunions.rapport.caracteres_par_partie', 40000)),
        ));
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('reunions', 'Réunions', 'reunions.index', 'micro', 17, groupe: 'pilotage');
        $this->app->make(Outils::class)->enregistrer(LireReunions::class, GererReunion::class, SupprimerReunion::class);

        $this->app->make(Veilles::class)->ajouter('reunions', 'Réunions', ReunionsASuivre::class, 35, externe: true);

        // Pastille « Réunion en cours » sur toutes les pages : l'enregistrement continue quand on change de page.
        $this->app->make(Panneaux::class)->ajouter('reunions.enregistreur', 'reunions::panneaux.enregistreur', fn (): array => [
            'reunionEnCours' => auth()->check() ? Reunion::query()->where('statut', StatutReunion::EnCours)->latest('debut_at')->first() : null,
        ], colonne: 'global');
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command(FinaliserReunions::class)
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->runInBackground()
            ->name('donald-reunions');
    }
}

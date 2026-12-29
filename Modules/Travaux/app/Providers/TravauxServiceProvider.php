<?php

namespace Modules\Travaux\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Travaux\Console\RelancerTravaux;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Outils\LancerTravail;
use Modules\Travaux\Outils\SuivreTravaux;
use Modules\Travaux\Outils\SupprimerTravail;
use Modules\Travaux\Services\AgentGere;
use Modules\Travaux\Services\ConsignesAgent;
use Modules\Travaux\Services\PlacesAgents;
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
        $this->app->make(Panneaux::class)->ajouter('travaux.volet', 'travaux::panneaux.volet', $this->volet(...), 10, 'volet');
    }

    /**
     * Agents du compte connecté, pour le volet de la discussion : au travail,
     * en attente d'une place, puis finis depuis moins d'une semaine.
     *
     * @return array<string, mixed>
     */
    private function volet(): array
    {
        $travaux = Travail::query()->visiblesPar(auth()->user());
        $actifs = (clone $travaux)->whereIn('statut', [StatutTravail::EnCours, StatutTravail::EnAttente])->oldest('id')->get();
        $places = $this->app->make(PlacesAgents::class);
        $placeLibre = $places->occupees() < $places->total();

        return [
            'auTravail' => $actifs->where('statut', StatutTravail::EnCours)->values(),
            'enAttente' => $actifs->where('statut', StatutTravail::EnAttente)->values(),
            'finis' => (clone $travaux)->whereNotIn('statut', [StatutTravail::EnCours, StatutTravail::EnAttente])
                ->where('updated_at', '>=', now()->subWeek())->with('sorties')->latest('fin_at')->limit(5)->get(),
            'places' => $places->total(),
            'placeLibre' => $placeLibre,
            // Rien ne bouge depuis cinq minutes : la file d'attente du serveur est sans doute arrêtée.
            'arretes' => $actifs->contains(fn (Travail $t): bool => ($t->statut === StatutTravail::EnCours || $placeLibre) && ($t->activite_at ?? $t->created_at)->lt(now()->subMinutes(5))),
        ];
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

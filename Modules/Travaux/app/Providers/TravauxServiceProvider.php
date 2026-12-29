<?php

namespace Modules\Travaux\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Previsions;
use Modules\Core\Support\Prevu;
use Modules\Core\Support\Veilles;
use Modules\Travaux\Console\LancerRecherches;
use Modules\Travaux\Console\RelancerTravaux;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Contracts\MoteurRecherche;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\RechercheReguliere;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Outils\LancerTravail;
use Modules\Travaux\Outils\RechercherInternet;
use Modules\Travaux\Outils\SuivreTravaux;
use Modules\Travaux\Outils\SupprimerTravail;
use Modules\Travaux\Services\AgentGere;
use Modules\Travaux\Services\ConsignesAgent;
use Modules\Travaux\Services\PlacesAgents;
use Modules\Travaux\Services\RechercheWeb;
use Modules\Travaux\Services\ReglagesAgent;
use Modules\Travaux\Veille\RecherchesASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TravauxServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Travaux';

    protected string $nameLower = 'travaux';

    /** @var string[] */
    protected array $commands = [
        RelancerTravaux::class,
        LancerRecherches::class,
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
        $this->app->bind(MoteurRecherche::class, fn (): MoteurRecherche => new RechercheWeb([
            'cle_api' => config('assistant.claude.cle_api'),
            'modele' => (string) (config('travaux.veille.modele') ?: config('assistant.claude.modele', 'claude-opus-5-5')),
        ]));
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Outils::class)->enregistrer(LancerTravail::class, SuivreTravaux::class, SupprimerTravail::class, RechercherInternet::class);
        $this->app->make(Navigation::class)->ajouter('veille', 'Veille', 'travaux.recherches.index', 'recherche', 21, groupe: 'pilotage', autorisation: 'suivre');
        $this->app->make(Veilles::class)->ajouter('recherches', 'Veille', RecherchesASuivre::class, 34, externe: true);
        $this->app->make(Previsions::class)->ajouter('recherches', 'Veille', 'recherche', fn (Carbon $debut, Carbon $fin): iterable => RechercheReguliere::query()->where('actif', true)->whereBetween('prochaine_le', [$debut, $fin])->limit(20)->get()
            ->map(fn (RechercheReguliere $r): Prevu => new Prevu($r->prochaine_le, Str::limit($r->question, 80), route('travaux.recherches.index'))));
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
        $schedule->command(LancerRecherches::class)
            ->everyTenMinutes()
            ->withoutOverlapping()
            ->name('donalde-recherches');
    }
}

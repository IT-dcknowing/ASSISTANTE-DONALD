<?php

namespace Modules\Taches\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Previsions;
use Modules\Core\Support\Prevu;
use Modules\Core\Support\Rubriques;
use Modules\Core\Support\Veilles;
use Modules\Taches\Console\PlanifierJournee;
use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Taches\Outils\CreerTache;
use Modules\Taches\Outils\ListerTaches;
use Modules\Taches\Outils\MettreAJourTache;
use Modules\Taches\Outils\PlanifierTaches;
use Modules\Taches\Outils\RestaurerTache;
use Modules\Taches\Outils\SupprimerTache;
use Modules\Taches\Services\PlanDuJour;
use Modules\Taches\Services\SansMiroir;
use Modules\Taches\Veille\TachesASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TachesServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Taches';

    protected string $nameLower = 'taches';

    /** @var string[] */
    protected array $commands = [
        PlanifierJournee::class,
    ];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        // Remplacé par le module des applications Flow, qui relie les tâches à TaskFlow.
        $this->app->bindIf(MiroirTaches::class, SansMiroir::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('taches', 'Tâches', 'taches.index', 'tache', 20, true, groupe: 'organisation');

        Tache::updated(function (Tache $tache): void {
            if ($tache->wasChanged('statut') && ! $tache->statut->estOuverte()) {
                PlanifierTaches::liberer($tache);
            }
        });
        Tache::deleted(PlanifierTaches::liberer(...));

        $this->app->make(Outils::class)->enregistrer(CreerTache::class, ListerTaches::class, MettreAJourTache::class, SupprimerTache::class, RestaurerTache::class, PlanifierTaches::class);

        $panneaux = $this->app->make(Panneaux::class);
        $panneaux->ajouter('taches.jour', 'taches::panneaux.jour', function (): array {
            $taches = Tache::query()->duJour()->parPriorite()->limit(15)->get();

            return ['taches' => $taches, 'enRetard' => $taches->filter->estEnRetard()->count()];
        }, 20);

        $panneaux->ajouter('taches.plan', 'taches::panneaux.plan', fn (): array => ['creneaux' => $this->app->make(PlanDuJour::class)->creneaux()], 15);

        $panneaux->ajouter('taches.parole', 'taches::panneaux.parole', fn (): array => self::paroleTenue(), 10, 'laterale');

        $this->app->make(Veilles::class)->ajouter('taches', 'Tâches', TachesASuivre::class, 30, dansRituels: true);

        // Tâches à venir ; celles qui ont déjà un créneau dans l'agenda ce jour-là y figurent déjà.
        $this->app->make(Previsions::class)->ajouter('taches', 'Tâche', 'tache', function (Carbon $debut, Carbon $fin): iterable {
            $placees = Evenement::query()->whereNotNull('tache_id')->entre($debut, $fin)->get()
                ->map(fn (Evenement $e): string => $e->tache_id.':'.$e->debut_at->toDateString())->flip();

            return Tache::query()->ouvertes()->whereBetween('echeance_at', [$debut, $fin])->orderBy('echeance_at')->limit(100)->get()
                ->reject(fn (Tache $t): bool => $placees->has($t->id.':'.$t->echeance_at->toDateString()))
                ->map(fn (Tache $t): Prevu => new Prevu($t->titre, $t->echeance_at, route('taches.show', $t), $t->interlocuteur ? 'Avec '.$t->interlocuteur : null, ! $t->aUneHeure(), $t->description));
        });

        $panneaux->ajouter('taches.volet', 'taches::panneaux.volet', fn (): array => [
            'taches' => Gate::allows('suivre') ? Tache::query()->duJour()->orderByRaw('statut = ? desc', [StatutTache::EnCours->value])->parPriorite()->limit(12)->get() : collect(),
        ], 20, 'volet');

        $this->app->make(Rubriques::class)->ajouter('plan', ['briefing', 'relance'], function (string $rituel, Carbon $jour): ?array {
            if (! $jour->isToday()) {
                return null;
            }
            $plan = $this->app->make(PlanDuJour::class);
            $plan->ajuster();
            $creneaux = $plan->creneaux()->filter(fn (array $c): bool => $c['fin']->isFuture());

            return $creneaux->isEmpty() ? null : [
                'titre' => $rituel === 'briefing' ? 'Votre journée, telle que je l’ai organisée' : 'La suite de votre journée',
                'lignes' => $creneaux->map(fn (array $c): string => $c['debut']->format('H\hi').'–'.$c['fin']->format('H\hi').' · '.$c['tache']->titre)->values()->all(),
            ];
        }, 15);

        $this->app->make(Rubriques::class)->ajouter('taches', ['briefing', 'relance', 'rapport', 'preparation'], function (string $rituel, Carbon $jour): ?array {
            $ligne = fn (Tache $t): string => trim(($t->echeance_at && $t->echeance_at->isSameDay($jour) ? $t->echeance_at->format('H\hi').' · ' : '').$t->titre.' ['.$t->pole->court().', '.$t->priorite->libelle().']'.($t->estEnRetard() ? ' — en retard' : ''));

            return match ($rituel) {
                'briefing' => ($taches = Tache::query()->duJour($jour)->parPriorite()->get())->isEmpty() ? null : [
                    'titre' => 'Tâches du jour, par priorité',
                    'lignes' => $taches->map($ligne)->all(),
                    'alerte' => $taches->contains(fn (Tache $t) => $t->estEnRetard()),
                ],
                'relance' => ($taches = Tache::query()->duJour($jour)->parPriorite()->limit(6)->get())->isEmpty() ? null : [
                    'titre' => 'Encore ouvert aujourd\'hui',
                    'lignes' => $taches->map($ligne)->all(),
                ],
                'rapport' => ($taches = Tache::query()->duJour($jour)->parPriorite()->get())->isEmpty() ? null : [
                    'titre' => 'Non bouclé — report proposé à demain',
                    'lignes' => $taches->map(fn (Tache $t) => $ligne($t).($t->reports >= 2 ? ' (déjà reportée '.$t->reports.' fois : faut-il la découper ou l\'abandonner ?)' : ''))->all(),
                    'alerte' => true,
                ],
                'preparation' => ($taches = Tache::query()->ouvertes()->whereBetween('echeance_at', [$jour->copy()->addDay()->startOfDay(), $jour->copy()->addDay()->endOfDay()])->parPriorite()->get())->isEmpty() ? null : [
                    'titre' => 'Tâches de demain',
                    'lignes' => $taches->map(fn (Tache $t) => ($t->echeance_at?->format('H\hi') ?? '').' · '.$t->titre.' ['.$t->pole->court().']')->all(),
                ],
                default => null,
            };
        }, 20);
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command(PlanifierJournee::class)
            ->everyFiveMinutes()
            ->between('5:00', '18:00')
            ->timezone(config('app.timezone'))
            ->withoutOverlapping()
            ->name('donald-plan-du-jour');
    }

    /**
     * Indicateur « parole tenue » : engagements tenus / engagements pris sur 7 jours (cahier §8).
     *
     * @return array{tenus: int, pris: int, taux: int}
     */
    public static function paroleTenue(): array
    {
        $debut = now()->subDays(6)->startOfDay();
        $fin = now()->endOfDay();

        $pris = Tache::query()->whereBetween('echeance_at', [$debut, $fin])->where('statut', '!=', StatutTache::Abandonnee)->count();
        $tenus = Tache::query()->whereBetween('echeance_at', [$debut, $fin])->where('statut', StatutTache::Faite)->count();

        return ['tenus' => $tenus, 'pris' => $pris, 'taux' => $pris > 0 ? (int) round($tenus / $pris * 100) : 100];
    }
}

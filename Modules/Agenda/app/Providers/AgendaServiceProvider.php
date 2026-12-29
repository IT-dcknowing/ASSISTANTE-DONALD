<?php

namespace Modules\Agenda\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Modules\Agenda\Console\LireGoogleAgenda;
use Modules\Agenda\Contracts\SynchroCalendrier;
use Modules\Agenda\Jobs\SynchroniserEvenement;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Outils\BilanAgenda;
use Modules\Agenda\Outils\ChercherCreneaux;
use Modules\Agenda\Outils\CreerEvenement;
use Modules\Agenda\Outils\ListerAgenda;
use Modules\Agenda\Outils\ModifierEvenement;
use Modules\Agenda\Outils\SupprimerEvenement;
use Modules\Agenda\Services\SynchroGoogle;
use Modules\Agenda\Services\SynchroNulle;
use Modules\Agenda\Veille\AgendaASuivre;
use Modules\Core\Console\VerifierRappelsAutonomes;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Previsions;
use Modules\Core\Support\Prevu;
use Modules\Core\Support\Rubriques;
use Modules\Core\Support\Veilles;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AgendaServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Agenda';

    protected string $nameLower = 'agenda';

    /** @var string[] */
    protected array $commands = [
        LireGoogleAgenda::class,
    ];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->singleton(SynchroCalendrier::class, function ($app): SynchroCalendrier {
            $google = new SynchroGoogle($app['config']->get('agenda.google'));

            return $google->estConfiguree() ? $google : new SynchroNulle;
        });
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('agenda', 'Agenda', 'agenda.index', 'agenda', 30, true, groupe: 'organisation');
        $this->app->make(Outils::class)->enregistrer(CreerEvenement::class, ListerAgenda::class, ModifierEvenement::class, SupprimerEvenement::class, ChercherCreneaux::class, BilanAgenda::class);
        $this->app->make(Panneaux::class)->ajouter('agenda.jour', 'agenda::panneaux.jour', fn (): array => [
            'evenements' => Evenement::query()->entre(now()->startOfDay(), now()->endOfDay())->get(),
        ], 20, 'laterale');

        $this->app->make(Veilles::class)->ajouter('agenda', 'Agenda', AgendaASuivre::class, 10);
        $this->app->make(Previsions::class)->ajouter('agenda', 'Agenda', 'agenda', fn (Carbon $debut, Carbon $fin): iterable => Evenement::query()->entre($debut, $fin)->limit(100)->get()
            ->map(fn (Evenement $e): Prevu => new Prevu(
                titre: $e->titre,
                // Un événement commencé la veille compte pour aujourd'hui.
                quand: $e->debut_at->copy()->max($debut),
                lien: route('agenda.show', $e),
                detail: $e->source === Evenement::SOURCE_PLAN ? 'Créneau réservé par Donalde' : $e->lieu,
                touteLaJournee: $e->toute_journee || $e->debut_at->lt($debut->copy()->startOfDay()),
                texte: $e->description,
            )));

        Evenement::saved(function (Evenement $evenement): void {
            if ($evenement->wasChanged('synchronise_at') || ! $this->app->make(SynchroCalendrier::class)->estConfiguree()) {
                return;
            }
            SynchroniserEvenement::dispatch($evenement)->afterCommit();
        });

        Evenement::deleted(function (Evenement $evenement): void {
            // Google injoignable ne doit pas empêcher la suppression ici.
            rescue(fn () => $this->app->make(SynchroCalendrier::class)->supprimer($evenement));
        });

        $this->app->make(Rubriques::class)->ajouter('agenda', ['briefing', 'preparation'], function (string $rituel, Carbon $jour): ?array {
            $cible = $rituel === 'preparation' ? $jour->copy()->addDay() : $jour;
            $evenements = Evenement::query()->rendezVous()->entre($cible->copy()->startOfDay(), $cible->copy()->endOfDay())->get();

            return $evenements->isEmpty() ? null : [
                'titre' => $rituel === 'preparation' ? 'Rendez-vous de demain' : 'Rendez-vous du jour',
                'lignes' => $evenements->map(fn (Evenement $e) => ($e->toute_journee ? 'Journée' : $e->debut_at->format('H\hi').'–'.$e->finEffective()->format('H\hi')).' · '.$e->titre.' ['.$e->pole->court().']'.($e->lieu ? ' — '.$e->lieu : ''))->all(),
                'externe' => $evenements->contains(fn (Evenement $e): bool => $e->source === Evenement::SOURCE_INVITATION),
            ];
        }, 10);
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command(LireGoogleAgenda::class)
            ->everyTenMinutes()
            ->withoutOverlapping()
            ->runInBackground()
            ->name('donald-agenda-google');

        // Un rendez-vous ajouté à la dernière minute est annoncé dans la minute ; lecture en base seulement.
        $schedule->command(VerifierRappelsAutonomes::class, ['--source' => 'agenda'])
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground()
            ->name('donalde-reunions-proches');
    }
}

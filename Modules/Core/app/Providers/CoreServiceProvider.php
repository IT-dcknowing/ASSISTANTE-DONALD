<?php

namespace Modules\Core\Providers;

use App\Models\User;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Modules\Core\Console\CreerAcces;
use Modules\Core\Console\CreerProprietaire;
use Modules\Core\Console\DoubleAuth;
use Modules\Core\Console\VerifierJournal;
use Modules\Core\Console\VerifierRappelsAutonomes;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Http\Middleware\ExigerDoubleAuth;
use Modules\Core\Http\Middleware\ReserveAuxAdministrateurs;
use Modules\Core\Models\AppareilAlerte;
use Modules\Core\Models\Mesure;
use Modules\Core\Models\Setting;
use Modules\Core\Outils\GererReglages;
use Modules\Core\Outils\PointsASuivre;
use Modules\Core\Outils\TraiterPoint;
use Modules\Core\Services\Alertes;
use Modules\Core\Services\Suivi;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Fcfa;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\PointAttention;
use Modules\Core\Support\Previsions;
use Modules\Core\Support\Rubriques;
use Modules\Core\Support\Veilles;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CoreServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Core';

    protected string $nameLower = 'core';

    /** @var string[] */
    protected array $commands = [
        CreerProprietaire::class,
        CreerAcces::class,
        VerifierJournal::class,
        DoubleAuth::class,
        VerifierRappelsAutonomes::class,
    ];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Navigation::class);
        $this->app->singleton(Panneaux::class);
        $this->app->singleton(Outils::class);
        $this->app->singleton(Rubriques::class);
        $this->app->singleton(Veilles::class);
        $this->app->singleton(Previsions::class);
        $this->app->singleton(ContexteOutils::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->securiser();
        $this->creerAccesApresMigration();

        $navigation = $this->app->make(Navigation::class);
        $navigation->ajouter('aujourdhui', "Aujourd'hui", 'core.aujourdhui', 'soleil', 10, true, groupe: 'pilotage');
        $navigation->ajouter('suivi', 'À suivre', 'core.suivi', 'eclair', 11, groupe: 'pilotage', autorisation: 'suivre');
        $navigation->ajouter('securite', 'Sécurité', 'core.securite', 'bouclier', 93, groupe: 'systeme', espace: Navigation::ESPACE_COMMUN);
        $navigation->ajouter('mes-connexions', 'Connexions', 'core.mes-connexions', 'cle', 82, groupe: 'systeme', autorisation: 'lire-courriels');
        $navigation->ajouter('reglages', 'Réglages', 'core.reglages', 'reglages', 95, groupe: 'systeme');

        $this->installerSuivi();
        $this->installerAlertes();

        Blade::directive('fcfa', fn (string $expression): string => '<?php echo e('.Fcfa::class."::format($expression)); ?>");

        View::composer('core::components.layouts.app', function ($view) use ($navigation): void {
            $view->with('navigation', $navigation->elements())
                ->with('navigationGroupes', $navigation->groupes())
                ->with('navigationMobile', $navigation->mobiles());
        });
    }

    /**
     * Suivi autonome : panneau d'accueil, outils de Donalde et rubrique des
     * rituels. Les points des modules qui ont déjà leur rubrique n'y sont pas répétés.
     */
    private function installerSuivi(): void
    {
        $this->app->make(Outils::class)->enregistrer(PointsASuivre::class, TraiterPoint::class, GererReglages::class);

        $this->app->make(Panneaux::class)->ajouter('core.suivi', 'core::panneaux.suivi', fn (): array => [
            'points' => Gate::allows('suivre') ? $this->app->make(Suivi::class)->parDelai()->flatten(1) : collect(),
        ], 10);

        $this->app->make(Rubriques::class)->ajouter('suivi', ['briefing', 'rapport'], function (): ?array {
            $veilles = $this->app->make(Veilles::class);
            $points = $this->app->make(Suivi::class)->points()->reject(fn (PointAttention $p): bool => $veilles->estDansRituels($p->source))->values();

            return $points->isEmpty() ? null : [
                'titre' => 'Ce qui attend votre retour ('.$points->count().')',
                'lignes' => $points->take(10)->map(fn (PointAttention $p): string => $p->ligne())->all(),
                'alerte' => $points->contains(fn (PointAttention $p): bool => $p->haute),
                'externe' => true,
            ];
        }, 12);
    }

    /**
     * Tout ce qui entre dans la cloche, quel que soit le module, part aussi sur
     * les appareils où le propriétaire a activé les alertes.
     */
    private function installerAlertes(): void
    {
        Event::listen(NotificationSent::class, function (NotificationSent $evenement): void {
            if ($evenement->channel === 'database' && $evenement->notifiable instanceof User && $evenement->response instanceof DatabaseNotification) {
                $this->app->make(Alertes::class)->diffuser($evenement->notifiable, $evenement->response);
            }
        });

        $this->app->make(Panneaux::class)->ajouter('core.alertes', 'core::panneaux.alertes', fn (): array => [
            'aActiver' => Gate::allows('suivre') && ! AppareilAlerte::query()->where('user_id', auth()->id())->exists(),
        ], 1);
    }

    /**
     * Purge quotidienne des mesures et vérification autonome des notifications (tâches/agenda).
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('model:prune', ['--model' => [Mesure::class]])->dailyAt('03:10')->name('donald-purge-mesures');
        $schedule->command(VerifierRappelsAutonomes::class)->everyFiveMinutes()->withoutOverlapping()->name('donald-notifications-autonomes');

        Setting::relire();
        foreach (['suivi.rappel_matin', 'suivi.rappel_apres_midi'] as $cle) {
            if (! Setting::actif($cle.'_actif')) {
                continue;
            }
            $schedule->command(VerifierRappelsAutonomes::class, ['--rappels'])
                ->dailyAt(ReglagesController::valeur($cle))
                ->timezone(config('app.timezone'))
                ->withoutOverlapping()
                ->name('donald-'.str_replace(['.', '_'], '-', $cle));
        }
    }

    /**
     * Après chaque « php artisan migrate » réussi, crée les comptes super
     * administrateur et administrateur manquants (scripts/acces.env ou .env).
     */
    private function creerAccesApresMigration(): void
    {
        Event::listen(CommandFinished::class, function (CommandFinished $evenement): void {
            if ($evenement->command !== 'migrate' || $evenement->exitCode !== 0 || $this->app->runningUnitTests()) {
                return;
            }

            if ($evenement->input->hasOption('pretend') && $evenement->input->getOption('pretend')) {
                return;
            }

            Artisan::call('donalde:acces', ['--auto' => true], $evenement->output);
        });
    }

    /**
     * Alias de middlewares (les middlewares globaux sont dans bootstrap/app.php), autorisations et garde-fous Eloquent.
     */
    private function securiser(): void
    {
        /** @var Router $routeur */
        $routeur = $this->app->make(Router::class);
        $routeur->aliasMiddleware('confirmation', ExigerConfirmationRecente::class);
        $routeur->aliasMiddleware('double-auth', ExigerDoubleAuth::class);
        $routeur->aliasMiddleware('reserve-admin', ReserveAuxAdministrateurs::class);

        Gate::define('administrer', fn ($utilisateur): bool => $utilisateur->estSuperAdmin() && $utilisateur->actif);

        // Le suivi réunit courriels, finances et vie privée : propriétaire seulement.
        Gate::define('suivre', fn ($utilisateur): bool => $utilisateur->role === Role::Proprietaire && $utilisateur->actif);

        // Hors production : toute requête N+1 ou attribut ignoré lève une exception.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
    }
}

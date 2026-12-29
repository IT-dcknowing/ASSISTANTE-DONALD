<?php

namespace Modules\Administration\Providers;

use App\Models\User;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Administration\Console\ChargerMemoireDeBase;
use Modules\Administration\Console\MettreAJour;
use Modules\Administration\Console\RemettreANeuf;
use Modules\Administration\Outils\ConsulterMemoire;
use Modules\Administration\Outils\EnregistrerMemoire;
use Modules\Administration\Outils\SupprimerMemoire;
use Modules\Administration\Services\Coffre;
use Modules\Administration\Services\Connexions;
use Modules\Core\Enums\Role;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AdministrationServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Administration';

    protected string $nameLower = 'administration';

    /** @var string[] */
    protected array $commands = [
        ChargerMemoireDeBase::class,
        MettreAJour::class,
        RemettreANeuf::class,
    ];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Connexions::class);
        $this->app->singleton(Coffre::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Connexions::class)->appliquer();
        $this->chargerMemoireApresMigration();

        $navigation = $this->app->make(Navigation::class);
        $ecrans = [
            ['administration', 'Vue d’ensemble', 'admin.index', 'serveur', 10, 'plateforme'],
            ['admin-connexions', 'Clés et connexions', 'admin.connexions.index', 'cle', 20, 'plateforme'],
            ['admin-memoire', 'Mémoire IA', 'admin.memoire.index', 'dossier', 25, 'plateforme'],
            ['admin-coffre', 'Coffre de clés', 'admin.coffre.index', 'cadenas', 30, 'plateforme'],
            ['admin-fonctionnalites', 'Fonctionnalités', 'admin.fonctionnalites.index', 'reglages', 40, 'plateforme'],
            ['admin-utilisateurs', 'Utilisateurs', 'admin.utilisateurs.index', 'utilisateurs', 50, 'plateforme'],
            ['admin-performances', 'Temps de réponse', 'admin.performances.index', 'eclair', 60, 'surveillance'],
            ['admin-logs', 'Journal technique', 'admin.logs.index', 'alerte', 70, 'surveillance'],
            ['admin-journal', 'Journal d’audit', 'admin.journal.index', 'journal', 80, 'surveillance'],
            ['admin-maintenance', 'Remise à neuf', 'admin.maintenance.index', 'reglages', 90, 'surveillance'],
        ];
        foreach ($ecrans as [$cle, $libelle, $route, $icone, $ordre, $groupe]) {
            $navigation->ajouter($cle, $libelle, $route, $icone, $ordre, groupe: $groupe, autorisation: 'administrer', espace: Navigation::ESPACE_ADMINISTRATION);
        }

        $this->app->make(Outils::class)->enregistrer(ConsulterMemoire::class, EnregistrerMemoire::class, SupprimerMemoire::class);

        Gate::define('gerer-memoire', fn (User $utilisateur): bool => in_array($utilisateur->role, [Role::SuperAdmin, Role::Proprietaire], true) && $utilisateur->actif);
        $navigation->ajouter('memoire-ia', 'Mémoire IA', 'memoire.index', 'dossier', 85, groupe: 'systeme', autorisation: 'gerer-memoire');
    }

    /**
     * La mémoire de base suit le cahier des charges : relue après chaque « php artisan migrate » réussi.
     */
    private function chargerMemoireApresMigration(): void
    {
        Event::listen(CommandFinished::class, function (CommandFinished $evenement): void {
            if ($evenement->command !== 'migrate' || $evenement->exitCode !== 0 || $this->app->runningUnitTests()
                || ($evenement->input->hasOption('pretend') && $evenement->input->getOption('pretend'))) {
                return;
            }

            // Une mise en ligne ne doit pas échouer pour la mémoire : la commande se relance à la main.
            rescue(fn () => Artisan::call('donalde:memoire:charger', [], $evenement->output));
        });
    }
}

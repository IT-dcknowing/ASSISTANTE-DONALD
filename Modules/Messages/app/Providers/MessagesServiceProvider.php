<?php

namespace Modules\Messages\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Enums\Role;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Veilles;
use Modules\Messages\Outils\AnnulerEnvoi;
use Modules\Messages\Outils\EnvoyerApresValidation;
use Modules\Messages\Outils\ListerEnvois;
use Modules\Messages\Outils\PreparerEnvoi;
use Modules\Messages\Veille\RelancesASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class MessagesServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Messages';

    protected string $nameLower = 'messages';

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Les e-mails partent au nom du propriétaire : lui seul les valide, pas le super administrateur.
        Gate::define('gerer-envois', fn (User $utilisateur): bool => $utilisateur->role === Role::Proprietaire && $utilisateur->actif);

        $this->app->make(Navigation::class)->ajouter('envois', 'Envois', 'messages.index', 'mail', 67, groupe: 'relations', autorisation: 'gerer-envois');

        $this->app->make(Veilles::class)->ajouter('relances', 'Sans réponse', RelancesASuivre::class, 45);

        $outils = $this->app->make(Outils::class);
        $outils->enregistrer(PreparerEnvoi::class);
        $outils->enregistrer(EnvoyerApresValidation::class);
        $outils->enregistrer(ListerEnvois::class, AnnulerEnvoi::class);
    }
}

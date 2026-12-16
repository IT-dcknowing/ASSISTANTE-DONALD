<?php

namespace Modules\Courriels\Providers;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Enums\Role;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Rubriques;
use Modules\Courriels\Console\ReleverCourriels;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Outils\LireCourriels;
use Modules\Courriels\Services\ClientImap;
use Modules\Courriels\Services\ResumeurClaude;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CourrielsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Courriels';

    protected string $nameLower = 'courriels';

    /** @var string[] */
    protected array $commands = [
        ReleverCourriels::class,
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
        $this->app->bind(BoiteMail::class, fn (): BoiteMail => new ClientImap(
            config('courriels.imap'),
            (int) config('courriels.releve.taille_max', 2_000_000),
        ));
        $this->app->bind(Resumeur::class, fn (): Resumeur => new ResumeurClaude([
            'cle_api' => config('assistant.claude.cle_api'),
            'modele' => (string) config('assistant.claude.modele', 'claude-opus-5-5'),
        ]));
    }

    public function boot(): void
    {
        parent::boot();

        // La boîte mail est privée : seul le propriétaire la lit, pas le super administrateur.
        Gate::define('lire-courriels', fn (User $utilisateur): bool => $utilisateur->role === Role::Proprietaire && $utilisateur->actif);
        Gate::define('gerer-boites-mail', fn (User $utilisateur): bool => in_array($utilisateur->role, [Role::Proprietaire, Role::SuperAdmin], true) && $utilisateur->actif);

        $this->app->make(Navigation::class)->ajouter('courriels', 'Mail', 'courriels.index', 'mail', 19, groupe: 'pilotage', autorisation: 'lire-courriels');
        $this->app->make(Navigation::class)->ajouter('courriels-boites', 'Boîtes mail (4)', 'courriels.boites.index', 'mail', 22, groupe: 'plateforme', autorisation: 'gerer-boites-mail', espace: Navigation::ESPACE_ADMINISTRATION);
        $this->app->make(Outils::class)->enregistrer(LireCourriels::class);

        $this->app->make(Rubriques::class)->ajouter('courriels', ['briefing'], function (string $rituel, Carbon $jour): ?array {
            $courriels = Courriel::query()
                ->whereBetween('recu_le', [$jour->copy()->subDay()->startOfDay(), $jour])
                ->latest('recu_le')
                ->get();

            if ($courriels->isEmpty()) {
                return null;
            }

            return [
                'titre' => 'Courriels reçus ('.$courriels->count().')',
                'lignes' => $courriels->groupBy('expediteur_email')->take(8)->map(function ($messages): string {
                    /** @var Courriel $dernier */
                    $dernier = $messages->first();
                    $nombre = $messages->count() > 1 ? ' ('.$messages->count().' messages)' : '';

                    return $dernier->expediteur().$nombre.' : '.($dernier->resume ?: $dernier->sujet ?: 'sans objet');
                })->values()->all(),
            ];
        }, 25);
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command(ReleverCourriels::class)
            ->everyTenMinutes()
            ->withoutOverlapping()
            ->runInBackground()
            ->name('donald-courriels');
    }
}

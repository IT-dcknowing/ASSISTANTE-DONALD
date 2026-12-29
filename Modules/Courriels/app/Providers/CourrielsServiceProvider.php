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
use Modules\Core\Support\Veilles;
use Modules\Courriels\Console\AttenteBoite;
use Modules\Courriels\Console\ControlerConnexions;
use Modules\Courriels\Console\EffacerBoite;
use Modules\Courriels\Console\PreparerBoites;
use Modules\Courriels\Console\ReleverCourriels;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Outils\ConsulterComptesRelies;
use Modules\Courriels\Outils\LireContenuCourriel;
use Modules\Courriels\Outils\LireCourriels;
use Modules\Courriels\Outils\ResumeAnciensCourriels;
use Modules\Courriels\Outils\TraiterCourriel;
use Modules\Courriels\Outils\TraiterPropositionCourriel;
use Modules\Courriels\Services\ClientImap;
use Modules\Courriels\Services\ResumeurClaude;
use Modules\Courriels\Veille\ComptesAReconnecter;
use Modules\Courriels\Veille\CourrielsASuivre;
use Modules\Courriels\Veille\CourrielsRecus;
use Modules\Courriels\Veille\EnvoisASuivre;
use Modules\Courriels\Veille\ResumeDesAnciens;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CourrielsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Courriels';

    protected string $nameLower = 'courriels';

    /** @var string[] */
    protected array $commands = [
        ReleverCourriels::class,
        PreparerBoites::class,
        AttenteBoite::class,
        EffacerBoite::class,
        ControlerConnexions::class,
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
            (int) config('courriels.releve.taille_max', 15_000_000),
        ));
        $this->app->bind(Resumeur::class, fn (): Resumeur => new ResumeurClaude([
            'cle_api' => config('assistant.claude.cle_api'),
            'modele' => (string) config('assistant.claude.modele', 'claude-opus-5-5'),
            'jetons_documents' => (int) config('courriels.documents.jetons_max', 150_000),
        ]));
    }

    public function boot(): void
    {
        parent::boot();

        // La boîte mail est privée : seul le propriétaire la lit, et seul le super admin configure les boîtes.
        Gate::define('lire-courriels', fn (User $utilisateur): bool => $utilisateur->role === Role::Proprietaire && $utilisateur->actif);
        Gate::define('gerer-boites-mail', fn (User $utilisateur): bool => $utilisateur->role === Role::SuperAdmin && $utilisateur->actif);

        Gate::define('effacer-boite-mail', fn (User $utilisateur): bool => in_array($utilisateur->role, [Role::Proprietaire, Role::SuperAdmin], true) && $utilisateur->actif);

        $this->app->make(Navigation::class)->ajouter('courriels', 'Mail', 'courriels.index', 'mail', 19, groupe: 'pilotage', autorisation: 'lire-courriels');
        $this->app->make(Outils::class)->enregistrer(LireCourriels::class, LireContenuCourriel::class, TraiterCourriel::class, ConsulterComptesRelies::class, TraiterPropositionCourriel::class, ResumeAnciensCourriels::class);

        $veilles = $this->app->make(Veilles::class);
        $veilles->ajouter('courriels', 'Courriels', CourrielsASuivre::class, 20, externe: true);
        $veilles->ajouter('courriels-recus', 'Courriels reçus, pour information', CourrielsRecus::class, 22, dansRituels: true, externe: true);
        $veilles->ajouter('connexions', 'Comptes à reconnecter', ComptesAReconnecter::class, 19);
        $veilles->ajouter('resume-anciens', 'Résumé des anciens mails', ResumeDesAnciens::class, 23);
        $veilles->ajouter('envois', 'E-mails à envoyer', EnvoisASuivre::class, 21);

        $this->app->make(Rubriques::class)->ajouter('courriels', ['briefing'], function (string $rituel, Carbon $jour): ?array {
            $tous = Courriel::query()
                ->whereBetween('recu_le', [$jour->copy()->subDay()->startOfDay(), $jour])
                ->latest('recu_le')
                ->get();

            if ($tous->isEmpty()) {
                return null;
            }

            // Ceux qui attendent un retour sont dans la rubrique du suivi ; les infolettres se comptent.
            [$secondaires, $courriels] = $tous->where('suivi', '!=', SuiviCourriel::ATraiter)
                ->partition(fn (Courriel $c): bool => in_array($c->categorie?->value, CategorieCourriel::secondaires(), true));

            return [
                'titre' => 'Courriels reçus ('.$tous->count().')',
                'externe' => true,
                'lignes' => $courriels->groupBy('expediteur_email')->take(8)->map(function ($messages): string {
                    /** @var Courriel $dernier */
                    $dernier = $messages->first();
                    $nombre = $messages->count() > 1 ? ' ('.$messages->count().' messages)' : '';

                    return $dernier->expediteur().$nombre.' : '.($dernier->resume ?: $dernier->sujet ?: 'sans objet');
                })->values()
                    ->when($secondaires->isNotEmpty(), fn ($lignes) => $lignes->push($secondaires->count().' message(s) automatique(s) ou infolettre(s), rien à faire.'))
                    ->all(),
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

        // Un Drive ne sert que de temps en temps : sans ce contrôle, un accès expiré passerait inaperçu.
        $schedule->command(ControlerConnexions::class)
            ->dailyAt('06:40')
            ->withoutOverlapping()
            ->name('donalde-connexions');

        // Google coupe parfois un accès sans prévenir : le Drive, lui, n'est pas relu toutes les dix minutes.
        $schedule->command(ControlerConnexions::class, ['--drive'])
            ->hourlyAt(20)
            ->withoutOverlapping()
            ->runInBackground()
            ->name('donalde-connexions-drive');
    }
}

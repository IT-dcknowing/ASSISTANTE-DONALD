<?php

namespace Modules\Integrations\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\ChannelManager;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\Setting;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Veilles;
use Modules\Integrations\Console\ControlerTaskFlow;
use Modules\Integrations\Console\ReleverEquipe;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Models\RapportEquipe;
use Modules\Integrations\Notifications\CanalWhatsApp;
use Modules\Integrations\Outils\AgirApplicationFlow;
use Modules\Integrations\Outils\ConsulterTaskFlow;
use Modules\Integrations\Outils\CreerTacheTaskFlow;
use Modules\Integrations\Outils\EnvoyerSms;
use Modules\Integrations\Outils\EnvoyerWhatsAppTiers;
use Modules\Integrations\Outils\GoogleDriveOutil;
use Modules\Integrations\Outils\LireWhatsApp;
use Modules\Integrations\Outils\ModifierTacheTaskFlow;
use Modules\Integrations\Outils\SuivreEquipe;
use Modules\Integrations\Outils\SupprimerTacheTaskFlow;
use Modules\Integrations\Services\BaseFlow;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\TaskFlowBase;
use Modules\Integrations\Services\TaskFlowHttp;
use Modules\Integrations\Veille\EquipeASuivre;
use Modules\Integrations\Veille\WhatsAppASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class IntegrationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Integrations';

    protected string $nameLower = 'integrations';

    /** @var string[] */
    protected array $commands = [
        ReleverEquipe::class,
        ControlerTaskFlow::class,
    ];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        // Accès complet s'il est réglé (adresse et jeton, ou pont), sinon sa base en lecture seule.
        $this->app->bind(TaskFlow::class, fn ($app): TaskFlow => ! $app->make(ClientFlow::class)->estConfiguree('taskflow') && $app->make(BaseFlow::class)->estConfiguree('taskflow')
            ? $app->make(TaskFlowBase::class)
            : $app->make(TaskFlowHttp::class));

        // Canal « whatsapp » pour les notifications (rituels) : propriétaire uniquement.
        $this->app->afterResolving(ChannelManager::class, function (ChannelManager $canaux, $app): void {
            $canaux->extend('whatsapp', fn () => $app->make(CanalWhatsApp::class));
        });
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('connexions', 'État des services', 'integrations.connexions', 'applications', 25, groupe: 'plateforme', autorisation: 'administrer', espace: Navigation::ESPACE_ADMINISTRATION);
        $this->app->make(Navigation::class)->ajouter('whatsapp', 'WhatsApp', 'integrations.whatsapp.index', 'telephone', 20, groupe: 'pilotage', autorisation: 'lire-courriels');
        $this->app->make(Navigation::class)->ajouter('equipe', 'Équipe', 'integrations.equipe', 'utilisateurs', 19, groupe: 'pilotage', autorisation: 'suivre');
        $this->app->make(Veilles::class)->ajouter('equipe', 'Équipe', EquipeASuivre::class, 24, externe: true);
        $this->app->make(Veilles::class)->ajouter('whatsapp', 'WhatsApp', WhatsAppASuivre::class, 22, externe: true);
        $this->app->make(Outils::class)->enregistrer(
            ConsulterTaskFlow::class,
            CreerTacheTaskFlow::class,
            ModifierTacheTaskFlow::class,
            SupprimerTacheTaskFlow::class,
            SuivreEquipe::class,
            AgirApplicationFlow::class,
            EnvoyerSms::class,
            EnvoyerWhatsAppTiers::class,
            LireWhatsApp::class,
            GoogleDriveOutil::class,
        );
    }

    /**
     * Relève toutes les heures en journée ; la même commande envoie le rapport de la
     * semaine dès que l'heure réglée est passée.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command(ReleverEquipe::class)
            ->cron('35 7-21 * * *')
            ->timezone(config('app.timezone'))
            ->withoutOverlapping()
            ->name('donalde-equipe');

        // À l'heure dite, sans attendre la relève suivante.
        Setting::relire();
        if (Setting::actif('equipe.rapport_actif')) {
            $schedule->command(ReleverEquipe::class)
                ->weeklyOn((int) ReglagesController::valeur('equipe.rapport_jour') % 7, ReglagesController::valeur('equipe.rapport_heure'))
                ->timezone(config('app.timezone'))
                ->withoutOverlapping()
                ->name('donalde-equipe-rapport');
        }
        $schedule->command('model:prune', ['--model' => [RapportEquipe::class]])->dailyAt('03:20')->name('donalde-purge-rapports-equipe');
    }
}

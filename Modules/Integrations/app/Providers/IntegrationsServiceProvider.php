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
use Modules\Integrations\Console\EchangerTaches;
use Modules\Integrations\Console\ReleverEquipe;
use Modules\Integrations\Console\RelierApplication;
use Modules\Integrations\Contracts\Remplisseur;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Models\RapportEquipe;
use Modules\Integrations\Models\Remplissage;
use Modules\Integrations\Notifications\CanalWhatsApp;
use Modules\Integrations\Outils\AgirApplicationFlow;
use Modules\Integrations\Outils\ConsulterTaskFlow;
use Modules\Integrations\Outils\EnvoyerSms;
use Modules\Integrations\Outils\EnvoyerWhatsAppTiers;
use Modules\Integrations\Outils\GoogleDriveOutil;
use Modules\Integrations\Outils\LireWhatsApp;
use Modules\Integrations\Outils\ModifierTacheTaskFlow;
use Modules\Integrations\Outils\RemplirFichier;
use Modules\Integrations\Outils\SuivreEquipe;
use Modules\Integrations\Outils\SupprimerTacheTaskFlow;
use Modules\Integrations\Services\BaseFlow;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\RemplisseurClaude;
use Modules\Integrations\Services\TachesDesDeuxCotes;
use Modules\Integrations\Services\TaskFlowBase;
use Modules\Integrations\Services\TaskFlowHttp;
use Modules\Integrations\Veille\EquipeASuivre;
use Modules\Integrations\Veille\TachesTaskFlowASuivre;
use Modules\Integrations\Veille\WhatsAppASuivre;
use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Models\Tache;
use Nwidart\Modules\Support\ModuleServiceProvider;

class IntegrationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Integrations';

    protected string $nameLower = 'integrations';

    /** @var string[] */
    protected array $commands = [
        ReleverEquipe::class,
        ControlerTaskFlow::class,
        RelierApplication::class,
        EchangerTaches::class,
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

        $this->app->bind(Remplisseur::class, fn (): Remplisseur => new RemplisseurClaude([
            'cle_api' => config('assistant.claude.cle_api'),
            'modele' => (string) config('assistant.claude.modele', 'claude-opus-5-5'),
        ]));

        // Une seule instance par demande : elle sait quand une valeur vient de TASKFLOW.
        $this->app->scoped(TachesDesDeuxCotes::class);
        $this->app->bind(MiroirTaches::class, TachesDesDeuxCotes::class);

        // Canal « whatsapp » pour les notifications (rituels) : propriétaire uniquement.
        $this->app->afterResolving(ChannelManager::class, function (ChannelManager $canaux, $app): void {
            $canaux->extend('whatsapp', fn () => $app->make(CanalWhatsApp::class));
        });
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('connexions', 'État des services', 'integrations.connexions', 'applications', 25, groupe: 'plateforme', autorisation: 'administrer', espace: Navigation::ESPACE_ADMINISTRATION);
        $this->app->make(Navigation::class)->ajouter('applications-reliees', 'Applications reliées', 'admin.applications', 'applications', 26, groupe: 'plateforme', autorisation: 'administrer', espace: Navigation::ESPACE_ADMINISTRATION);
        $this->app->make(Navigation::class)->ajouter('whatsapp', 'WhatsApp', 'integrations.whatsapp.index', 'telephone', 20, groupe: 'pilotage', autorisation: 'lire-courriels');
        $this->app->make(Navigation::class)->ajouter('equipe', 'Équipe', 'integrations.equipe', 'utilisateurs', 19, groupe: 'pilotage', autorisation: 'suivre');
        Tache::created(fn (Tache $t) => $this->app->make(TachesDesDeuxCotes::class)->noterCreation($t));
        Tache::updated(fn (Tache $t) => $this->app->make(TachesDesDeuxCotes::class)->noterModification($t));
        Tache::deleted(fn (Tache $t) => $this->app->make(TachesDesDeuxCotes::class)->noterSuppression($t));
        Tache::restored(fn (Tache $t) => $this->app->make(TachesDesDeuxCotes::class)->noterRestauration($t));

        $this->app->make(Veilles::class)->ajouter('taches-taskflow', 'TaskFlow', TachesTaskFlowASuivre::class, 25, externe: true);
        $this->app->make(Veilles::class)->ajouter('equipe', 'Équipe', EquipeASuivre::class, 24, externe: true);
        $this->app->make(Veilles::class)->ajouter('whatsapp', 'WhatsApp', WhatsAppASuivre::class, 22, externe: true);
        $this->app->make(Outils::class)->enregistrer(
            ConsulterTaskFlow::class,
            ModifierTacheTaskFlow::class,
            SupprimerTacheTaskFlow::class,
            SuivreEquipe::class,
            AgirApplicationFlow::class,
            EnvoyerSms::class,
            EnvoyerWhatsAppTiers::class,
            LireWhatsApp::class,
            GoogleDriveOutil::class,
            RemplirFichier::class,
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
        // Envoi des tâches en attente ; toutes les dix minutes en journée, lecture des changements.
        $schedule->command(EchangerTaches::class)->everyMinute()->withoutOverlapping(10)->name('donalde-taches-taskflow');
        $schedule->command('model:prune', ['--model' => [RapportEquipe::class, Remplissage::class]])->dailyAt('03:20')->name('donalde-purge-rapports-equipe');
    }
}

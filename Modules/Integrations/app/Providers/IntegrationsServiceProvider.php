<?php

namespace Modules\Integrations\Providers;

use Illuminate\Notifications\ChannelManager;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Veilles;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Notifications\CanalWhatsApp;
use Modules\Integrations\Outils\AgirApplicationFlow;
use Modules\Integrations\Outils\ConsulterTaskFlow;
use Modules\Integrations\Outils\CreerTacheTaskFlow;
use Modules\Integrations\Outils\EnvoyerSms;
use Modules\Integrations\Outils\EnvoyerWhatsAppTiers;
use Modules\Integrations\Outils\GoogleDriveOutil;
use Modules\Integrations\Outils\LireWhatsApp;
use Modules\Integrations\Outils\ModifierTacheTaskFlow;
use Modules\Integrations\Outils\SupprimerTacheTaskFlow;
use Modules\Integrations\Services\TaskFlowHttp;
use Modules\Integrations\Veille\WhatsAppASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class IntegrationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Integrations';

    protected string $nameLower = 'integrations';

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(TaskFlow::class, TaskFlowHttp::class);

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
        $this->app->make(Veilles::class)->ajouter('whatsapp', 'WhatsApp', WhatsAppASuivre::class, 22, externe: true);
        $this->app->make(Outils::class)->enregistrer(
            ConsulterTaskFlow::class,
            CreerTacheTaskFlow::class,
            ModifierTacheTaskFlow::class,
            SupprimerTacheTaskFlow::class,
            AgirApplicationFlow::class,
            EnvoyerSms::class,
            EnvoyerWhatsAppTiers::class,
            LireWhatsApp::class,
            GoogleDriveOutil::class,
        );
    }
}

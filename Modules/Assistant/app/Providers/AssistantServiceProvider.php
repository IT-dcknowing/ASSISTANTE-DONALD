<?php

namespace Modules\Assistant\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Modules\Assistant\Console\ClonerVoix;
use Modules\Assistant\Console\PreparerVoix;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Assistant\Contracts\Transcription;
use Modules\Assistant\Outils\GererDiscussions;
use Modules\Assistant\Outils\LireStyleSite;
use Modules\Assistant\Outils\SupprimerDiscussion;
use Modules\Assistant\Services\Consignes;
use Modules\Assistant\Services\EspaceAnalyse;
use Modules\Assistant\Services\ExecuteurOutils;
use Modules\Assistant\Services\MoteurClaude;
use Modules\Assistant\Services\MoteurNonConfigure;
use Modules\Assistant\Services\PiecesJointes;
use Modules\Assistant\Services\SuiviReponse;
use Modules\Assistant\Services\SyntheseElevenLabs;
use Modules\Assistant\Services\SyntheseNavigateur;
use Modules\Assistant\Services\TranscriptionElevenLabs;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AssistantServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Assistant';

    protected string $nameLower = 'assistant';

    /** @var string[] */
    protected array $commands = [
        ClonerVoix::class,
        PreparerVoix::class,
    ];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(MoteurDonalde::class, function ($app): MoteurDonalde {
            $moteur = new MoteurClaude($app['config']->get('assistant.claude'), $app->make(ExecuteurOutils::class), $app->make(Consignes::class), $app->make(PiecesJointes::class), espace: $app->make(EspaceAnalyse::class), suivi: $app->make(SuiviReponse::class), contexte: $app->make(ContexteOutils::class));

            return $moteur->estConfigure() ? $moteur : new MoteurNonConfigure;
        });

        $this->app->singleton(SuiviReponse::class);
        $this->app->bind(EspaceAnalyse::class, fn ($app): EspaceAnalyse => new EspaceAnalyse((array) $app['config']->get('assistant.fichiers'), $app->make(PiecesJointes::class)));

        $this->app->bind(SyntheseVocale::class, function ($app): SyntheseVocale {
            $synthese = new SyntheseElevenLabs($app['config']->get('assistant.voix'));

            return $synthese->estConfiguree() ? $synthese : new SyntheseNavigateur;
        });

        $this->app->bind(Transcription::class, fn ($app): Transcription => new TranscriptionElevenLabs($app['config']->get('assistant.voix')));
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('assistant', 'Parler à Donalde', 'assistant.index', 'donalde', 15, groupe: 'pilotage');
        $this->app->make(Outils::class)->enregistrer(GererDiscussions::class, SupprimerDiscussion::class, LireStyleSite::class);

        // Document ouvert à droite sur toutes les pages ; il reste ouvert quand on change de page.
        $this->app->make(Panneaux::class)->ajouter('assistant.lecteur', 'assistant::volet.lecteur', fn (): array => [], colonne: 'global');

        // Renommer ou supprimer une discussion : réservé au propriétaire de Donalde.
        Gate::define('gerer-conversations', fn (User $utilisateur): bool => $utilisateur->role === Role::Proprietaire && $utilisateur->actif);
    }
}

<?php

namespace Modules\Documents\Providers;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Assistant\Models\Message;
use Modules\Core\Enums\Role;
use Modules\Core\Events\FichiersBientotEffaces;
use Modules\Core\Events\FichiersEffaces;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\PropositionCourriel;
use Modules\Documents\Console\RangerDocuments;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DossierDocuments;
use Modules\Documents\Outils\ChercherDocuments;
use Modules\Documents\Outils\RangerDocument;
use Modules\Documents\Services\Rangement;
use Modules\Integrations\Models\Remplissage;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Tiers;
use Modules\Travaux\Models\FichierTravail;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DocumentsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Documents';

    protected string $nameLower = 'documents';

    /** @var string[] */
    protected array $commands = [RangerDocuments::class];

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Les documents viennent surtout de la boîte mail, réservée au propriétaire.
        Gate::define('gerer-documents', fn (User $utilisateur): bool => $utilisateur->role === Role::Proprietaire && $utilisateur->actif);

        $this->app->make(Outils::class)->enregistrer(ChercherDocuments::class, RangerDocument::class);

        $this->app->make(Panneaux::class)->ajouter('documents.tache', 'documents::panneaux.tache', $this->courrielDeLaTache(...), colonne: 'tache');

        $this->rangerAuFilDeLEau();
    }

    /**
     * Sur la fiche d'une tâche née d'un courriel : ce courriel et ses documents, à ouvrir sans la quitter.
     *
     * @return array{courriel: ?Courriel, documents: Collection<int, Document>}
     */
    private function courrielDeLaTache(): array
    {
        $tache = request()->route('tache');
        $courriel = $tache instanceof Tache && Gate::allows('gerer-documents')
            ? PropositionCourriel::query()->where('type', TypeProposition::Tache)->where('resultat_id', $tache->id)->latest('id')->first()?->courriel
            : null;

        return [
            'courriel' => $courriel,
            'documents' => $courriel === null ? new Collection : Document::query()->where('source', Document::COURRIEL)->where('source_id', $courriel->id)->orderBy('source_indice')->get(),
        ];
    }

    /**
     * Chaque document se range dès son arrivée. Une panne du rangement ne bloque
     * jamais un courriel ni une discussion : la commande de nuit rattrape.
     */
    private function rangerAuFilDeLEau(): void
    {
        $rangement = fn (): Rangement => $this->app->make(Rangement::class);

        Courriel::saved(function (Courriel $courriel) use ($rangement): void {
            // Le classement relit les messages sans leurs pièces : elles manquent alors ici.
            if ($courriel->wasChanged('categorie') && ! array_key_exists('pieces_jointes', $courriel->getAttributes())) {
                rescue(fn () => $rangement()->courriel(Courriel::query()->findOrFail($courriel->id)));

                return;
            }
            if (! empty($courriel->pieces_jointes) && ($courriel->wasRecentlyCreated || $courriel->wasChanged(['pieces_jointes', 'categorie', 'suspect']))) {
                rescue(fn () => $rangement()->courriel($courriel));
            }
        });
        Message::saved(function (Message $message) use ($rangement): void {
            if (! empty($message->pieces) && ($message->wasRecentlyCreated || $message->wasChanged('pieces'))) {
                rescue(fn () => $rangement()->message($message));
            }
        });
        Remplissage::saved(function (Remplissage $remplissage) use ($rangement): void {
            if ($remplissage->resultat !== null && $remplissage->wasChanged('resultat')) {
                rescue(fn () => $rangement()->remplissage($remplissage));
            }
        });
        FichierTravail::created(fn (FichierTravail $fichier) => rescue(fn () => $rangement()->fichierDeTravail($fichier)));

        // Une fiche client ajoutée ou renommée : son dossier prend son nom, et ce qui attendait un client est relu.
        Tiers::saved(function (Tiers $tiers) use ($rangement): void {
            if ($tiers->wasRecentlyCreated || $tiers->wasChanged(['raison_sociale', 'sigle', 'email', 'site_web', 'type'])) {
                rescue(function () use ($tiers, $rangement): void {
                    DossierDocuments::query()->where('tiers_id', $tiers->id)->get()->each(fn (DossierDocuments $d) => $d->update(['nom' => $tiers->raison_sociale]));
                    if (Document::query()->where('range_a_la_main', false)->whereIn('espace', [Espace::AClasser, Espace::Clients])->exists()) {
                        $rangement()->relire();
                    }
                });
            }
        });

        Event::listen(FichiersBientotEffaces::class, fn (FichiersBientotEffaces $e) => rescue(fn () => $rangement()->garder($e->source, $e->ids)));
        Event::listen(FichiersEffaces::class, fn () => rescue(fn () => $rangement()->nettoyer()));
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command(RangerDocuments::class)
            ->dailyAt('03:20')
            ->withoutOverlapping()
            ->runInBackground()
            ->name('donalde-documents');
    }
}

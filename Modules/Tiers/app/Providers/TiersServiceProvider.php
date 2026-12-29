<?php

namespace Modules\Tiers\Providers;

use Illuminate\Support\Carbon;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Rubriques;
use Modules\Core\Support\Veilles;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Outils\EcheancesMissions;
use Modules\Tiers\Outils\EnregistrerMission;
use Modules\Tiers\Outils\EnregistrerTiers;
use Modules\Tiers\Outils\NoterInteraction;
use Modules\Tiers\Outils\RechercherTiers;
use Modules\Tiers\Outils\SupprimerInteraction;
use Modules\Tiers\Outils\SupprimerMission;
use Modules\Tiers\Outils\SupprimerTiers;
use Modules\Tiers\Outils\TraiterEcheanceMission;
use Modules\Tiers\Veille\MissionsASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TiersServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Tiers';

    protected string $nameLower = 'tiers';

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $navigation = $this->app->make(Navigation::class);
        $navigation->ajouter('clients', 'Clients & Fournisseurs', 'tiers.clients', 'clients', 64, groupe: 'relations');
        $navigation->ajouter('missions', 'Missions', 'tiers.missions.index', 'dossier', 65, groupe: 'relations');

        $outils = $this->app->make(Outils::class);
        $outils->enregistrer(RechercherTiers::class);
        $outils->enregistrer(EcheancesMissions::class, EnregistrerTiers::class, SupprimerTiers::class, EnregistrerMission::class, SupprimerMission::class, TraiterEcheanceMission::class, NoterInteraction::class, SupprimerInteraction::class);

        $this->app->make(Veilles::class)->ajouter('missions', 'Échéances clients', MissionsASuivre::class, 25, dansRituels: true);

        $this->app->make(Rubriques::class)->ajouter('missions', ['briefing', 'preparation'], function (string $rituel, Carbon $jour): ?array {
            $missions = Mission::query()->with('tiers:id,raison_sociale,sigle')
                ->echeantAvant($jour->copy()->addDays($rituel === 'preparation' ? 1 : 7))
                ->orderBy('prochaine_echeance')->limit(10)->get();

            return $missions->isEmpty() ? null : [
                'titre' => 'Échéances clients',
                'lignes' => $missions->map(fn (Mission $m): string => ($m->prochaine_echeance->lt($jour->copy()->startOfDay()) ? 'EN RETARD · ' : '')
                    .$m->prochaine_echeance->format('d/m').' · '.$m->tiers->nomAffiche().' — '.$m->type->libelle().($m->echeance_libelle ? ' : '.$m->echeance_libelle : ''))->all(),
                'alerte' => $missions->contains(fn (Mission $m): bool => $m->prochaine_echeance->lt($jour->copy()->startOfDay())),
            ];
        }, 30);
    }
}

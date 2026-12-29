<?php

namespace Modules\PlanDeMatch\Providers;

use Illuminate\Support\Carbon;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Rubriques;
use Modules\Core\Support\Veilles;
use Modules\PlanDeMatch\Models\Routine;
use Modules\PlanDeMatch\Outils\ConsulterPlan;
use Modules\PlanDeMatch\Outils\EnregistrerElementPlan;
use Modules\PlanDeMatch\Outils\PointerRoutine;
use Modules\PlanDeMatch\Outils\SupprimerObjectif;
use Modules\PlanDeMatch\Outils\SupprimerProjet;
use Modules\PlanDeMatch\Outils\SupprimerRoutine;
use Modules\PlanDeMatch\Veille\PlanASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PlanDeMatchServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'PlanDeMatch';

    protected string $nameLower = 'plandematch';

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('plan', 'Plan de match', 'plan.index', 'plan', 40, groupe: 'organisation');
        $this->app->make(Outils::class)->enregistrer(
            PointerRoutine::class, ConsulterPlan::class, EnregistrerElementPlan::class,
            SupprimerObjectif::class, SupprimerProjet::class, SupprimerRoutine::class,
        );
        $this->app->make(Panneaux::class)->ajouter('plan.routines', 'plandematch::panneaux.routines', function (): array {
            $routines = Routine::query()->orderBy('heure_debut')->get()->filter->estPrevueLe(today())->values();

            return ['routines' => $routines, 'chaines' => $routines->mapWithKeys(fn (Routine $r) => [$r->id => $r->chaine()])];
        }, 30);

        $this->app->make(Veilles::class)->ajouter('plan', 'Projets et habitudes', PlanASuivre::class, 60);

        $this->app->make(Rubriques::class)->ajouter('routines', ['briefing', 'rapport'], function (string $rituel, Carbon $jour): ?array {
            $routines = Routine::query()->orderBy('heure_debut')->get()->filter->estPrevueLe($jour)->values();
            if ($routines->isEmpty()) {
                return null;
            }

            if ($rituel === 'briefing') {
                return [
                    'titre' => 'Habitudes du jour — ne pas briser la chaîne',
                    'lignes' => $routines->map(fn (Routine $r) => trim(($r->creneau() ?? '').' · '.$r->intitule.' — chaîne de '.$r->chaine($jour).' jour(s)'.($r->aManqueHier($jour) ? ' — manquée hier : ne jamais manquer deux fois de suite' : ''), ' ·'))->all(),
                    'alerte' => $routines->contains(fn (Routine $r) => $r->aManqueHier($jour)),
                ];
            }

            $restantes = $routines->reject(fn (Routine $r) => $r->estFaiteLe($jour));
            $lignes = $restantes->map(fn (Routine $r) => $r->intitule.' : pas encore pointée')->all();
            $lignes[] = 'As-tu fait l\'action qui produit le résultat, ou seulement de la préparation ?';

            return ['titre' => 'Habitudes', 'lignes' => $lignes, 'alerte' => $restantes->isNotEmpty()];
        }, 30);
    }
}

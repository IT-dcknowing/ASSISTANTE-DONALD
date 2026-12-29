<?php

namespace Modules\Finances\Providers;

use Illuminate\Support\Carbon;
use Modules\Core\Models\Setting;
use Modules\Core\Support\Fcfa;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Previsions;
use Modules\Core\Support\Prevu;
use Modules\Core\Support\Rubriques;
use Modules\Core\Support\Veilles;
use Modules\Finances\Models\Mouvement;
use Modules\Finances\Models\PaiementRecurrent;
use Modules\Finances\Outils\AjouterPaiementRecurrent;
use Modules\Finances\Outils\EnregistrerMouvement;
use Modules\Finances\Outils\GererBudget;
use Modules\Finances\Outils\GererPaiementRecurrent;
use Modules\Finances\Outils\ListerMouvements;
use Modules\Finances\Outils\ModifierMouvement;
use Modules\Finances\Outils\ProposerTransfert;
use Modules\Finances\Outils\SoldesTresorerie;
use Modules\Finances\Outils\SupprimerLigneBudget;
use Modules\Finances\Outils\SupprimerMouvement;
use Modules\Finances\Outils\SupprimerPaiementRecurrent;
use Modules\Finances\Outils\ValiderMouvement;
use Modules\Finances\Services\Tresorerie;
use Modules\Finances\Veille\FinancesASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FinancesServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Finances';

    protected string $nameLower = 'finances';

    /** @var string[] */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('finances', 'Trésorerie', 'finances.index', 'finances', 50, true, groupe: 'finances');
        $this->app->make(Outils::class)->enregistrer(
            EnregistrerMouvement::class, SoldesTresorerie::class, AjouterPaiementRecurrent::class,
            ListerMouvements::class, ModifierMouvement::class, ValiderMouvement::class, SupprimerMouvement::class, ProposerTransfert::class,
            GererPaiementRecurrent::class, SupprimerPaiementRecurrent::class, GererBudget::class, SupprimerLigneBudget::class,
        );
        $this->app->make(Panneaux::class)->ajouter('finances.echeances', 'finances::panneaux.echeances', fn (): array => [
            'paiements' => PaiementRecurrent::query()->where('actif', true)->where('prochaine_echeance', '<=', now()->addDays(10))->orderBy('prochaine_echeance')->limit(6)->get(),
        ], 30, 'laterale');

        $this->app->make(Veilles::class)->ajouter('finances', 'Finances', FinancesASuivre::class, 40, dansRituels: true);
        $this->app->make(Previsions::class)->ajouter('finances', 'Paiement', 'finances', fn (Carbon $debut, Carbon $fin): iterable => PaiementRecurrent::query()->where('actif', true)
            ->whereBetween('prochaine_echeance', [$debut->toDateString(), $fin->toDateString()])->orderBy('prochaine_echeance')->get()
            ->map(fn (PaiementRecurrent $p): Prevu => new Prevu($p->libelle, $p->prochaine_echeance, route('finances.paiements.index'), Fcfa::format($p->montant), true)));

        $this->app->make(Rubriques::class)->ajouter('finances', ['briefing', 'rapport'], function (string $rituel, Carbon $jour): ?array {
            if ($rituel === 'briefing') {
                $paiements = PaiementRecurrent::query()->where('actif', true)->get()->filter->estARappeler();

                return $paiements->isEmpty() ? null : [
                    'titre' => 'Échéances de paiement',
                    'lignes' => $paiements->map(fn (PaiementRecurrent $p) => $p->libelle.' : '.Fcfa::format($p->montant).' — '.($p->joursRestants() < 0 ? 'EN RETARD' : ($p->joursRestants() === 0 ? "aujourd'hui" : 'dans '.$p->joursRestants().' jour(s)')))->values()->all(),
                    'alerte' => $paiements->contains(fn (PaiementRecurrent $p) => $p->joursRestants() <= 0),
                ];
            }

            $soldes = $this->app->make(Tresorerie::class)->soldes($jour->copy()->startOfDay(), $jour->copy()->endOfDay());
            $seuil = (int) Setting::lire('finances.seuil_alerte', 100000);
            $lignes = $soldes['comptes']->map(fn (array $l) => $l['compte']->libelle.' : '.Fcfa::format($l['cloture']).($l['cloture'] < $seuil ? ' — sous le seuil' : ''))->all();
            if (($aValider = Mouvement::query()->where('valide', false)->count()) > 0) {
                $lignes[] = $aValider.' mouvement(s) proposé(s) à valider.';
            }
            $lignes[] = 'Pensez au comptage de la caisse.';

            return ['titre' => 'Soldes du jour', 'lignes' => $lignes, 'alerte' => $soldes['comptes']->contains(fn (array $l) => $l['cloture'] < $seuil)];
        }, 40);
    }
}

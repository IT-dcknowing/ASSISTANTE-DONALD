<?php

namespace Modules\Rituels\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\Setting;
use Modules\Core\Support\Navigation;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Previsions;
use Modules\Core\Support\Prevu;
use Modules\Core\Support\Rubriques;
use Modules\Core\Support\Veilles;
use Modules\Messages\Services\Expedition;
use Modules\Rituels\Console\FaireBilan;
use Modules\Rituels\Console\LancerRituel;
use Modules\Rituels\Contracts\RedacteurBilan;
use Modules\Rituels\Models\Rapport;
use Modules\Rituels\Outils\LireRapports;
use Modules\Rituels\Outils\OutilBilanDuMois;
use Modules\Rituels\Outils\SupprimerRapport;
use Modules\Rituels\Services\BilanDuJour;
use Modules\Rituels\Services\EnvoiBilan;
use Modules\Rituels\Services\RedacteurBilanClaude;
use Modules\Rituels\Veille\BilansASuivre;
use Nwidart\Modules\Support\ModuleServiceProvider;

class RituelsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Rituels';

    protected string $nameLower = 'rituels';

    /** @var string[] */
    protected array $commands = [
        LancerRituel::class,
        FaireBilan::class,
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
        $this->app->bind(RedacteurBilan::class, fn (): RedacteurBilan => new RedacteurBilanClaude([
            'cle_api' => config('assistant.claude.cle_api'),
            'modele' => (string) config('assistant.claude.modele', 'claude-opus-5-5'),
        ]));
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(Navigation::class)->ajouter('rapports', 'Rapports & rappels', 'rituels.index', 'rapports', 18, groupe: 'pilotage');
        $this->app->make(Navigation::class)->ajouter('bilans', 'Bilan du mois', 'bilans.index', 'journal', 20, groupe: 'pilotage', autorisation: 'lire-courriels');
        $this->app->make(Veilles::class)->ajouter('bilans', 'Bilan du mois', BilansASuivre::class, 18);
        $this->app->make(Panneaux::class)->ajouter('bilans.adresse', 'rituels::bilan.reglage', fn (): array => [
            'adresses' => $this->app->make(EnvoiBilan::class)->adresses(),
            'adresse' => $this->app->make(EnvoiBilan::class)->adresse(),
            'envoiPret' => $this->app->make(Expedition::class)->estConfiguree(),
        ], colonne: 'reglages');
        $this->app->make(Outils::class)->enregistrer(LireRapports::class, SupprimerRapport::class, OutilBilanDuMois::class);
        $this->app->make(Previsions::class)->ajouter('rituels', 'Donalde', 'soleil', $this->prochainsPassages(...));

        $rubriques = $this->app->make(Rubriques::class);
        $rubriques->ajouter('fait', ['briefing', 'rapport'], function (string $rituel, Carbon $jour): ?array {
            $lignes = $this->app->make(BilanDuJour::class)->fait($rituel === 'briefing' ? $jour->subDay() : $jour);

            return $lignes === [] ? null : ['titre' => $rituel === 'briefing' ? 'Fait hier' : 'Fait aujourd’hui', 'lignes' => $lignes];
        }, 5);
        $rubriques->ajouter('reporte', ['rapport'], function (string $rituel, Carbon $jour): ?array {
            $lignes = $this->app->make(BilanDuJour::class)->reporte($jour);

            return $lignes === [] ? null : ['titre' => 'Reporté', 'lignes' => $lignes];
        }, 21);
    }

    /**
     * Le prochain passage de chaque rituel : les suivants reviennent chaque jour aux mêmes heures.
     *
     * @return iterable<Prevu>
     */
    private function prochainsPassages(Carbon $debut, Carbon $fin): iterable
    {
        foreach (self::horaires() as $type => $heures) {
            $prochain = collect($heures)
                ->map(fn (string $heure): Carbon => today()->setTimeFromTimeString($heure))
                ->map(fn (Carbon $quand): Carbon => $quand->isPast() ? $quand->addDay() : $quand)
                ->min();
            if ($prochain !== null && $prochain->between($debut, $fin)) {
                yield new Prevu(
                    Rapport::TYPES[$type] ?? ucfirst($type),
                    $prochain,
                    route('core.reglages').'#rdv-'.$type,
                    'Chaque jour',
                    texte: ReglagesController::RENDEZ_VOUS[$type]['aide'].($type === 'relance' ? ' Aux heures suivantes : '.implode(', ', $heures).'.' : ''),
                    bouton: 'Changer l’heure ou couper',
                );
            }
        }
    }

    /**
     * Heures modifiables depuis l'écran Réglages, fuseau Africa/Abidjan (prompt n°3).
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $fuseau = config('app.timezone');
        Setting::relire();

        // La commande décide elle-même s'il y a un bilan à faire : un 1er du mois manqué se rattrape.
        $schedule->command(FaireBilan::class)
            ->everyThirtyMinutes()
            ->between('6:00', '21:00')
            ->timezone($fuseau)
            ->withoutOverlapping()
            ->runInBackground()
            ->name('donalde-bilan');

        foreach (self::horaires() as $type => $heures) {
            foreach ($heures as $heure) {
                $schedule->command(LancerRituel::class, [$type])
                    ->dailyAt($heure)
                    ->timezone($fuseau)
                    ->withoutOverlapping()
                    ->name("donalde-{$type}-{$heure}");
            }
        }
    }

    /**
     * Heures de passage de chaque rituel activé.
     *
     * @return array<string, list<string>>
     */
    public static function horaires(): array
    {
        $lire = ReglagesController::valeur(...);
        $minutes = fn (string $heure): int => (int) substr($heure, 0, 2) * 60 + (int) substr($heure, 3, 2);

        $debut = $minutes($lire('rituels.relance_debut'));
        $pas = max(1, (int) $lire('rituels.relance_intervalle')) * 60;
        $relances = [];
        for ($m = $debut; $m <= max($debut, $minutes($lire('rituels.relance_fin'))); $m += $pas) {
            $relances[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        }

        return array_filter([
            'briefing' => [$lire('rituels.briefing')],
            'relance' => $relances,
            'rapport' => [$lire('rituels.rapport')],
            'preparation' => [$lire('rituels.preparation')],
        ], fn (string $type): bool => Setting::actif("rituels.{$type}_actif"), ARRAY_FILTER_USE_KEY);
    }
}

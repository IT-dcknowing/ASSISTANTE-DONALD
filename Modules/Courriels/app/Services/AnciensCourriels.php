<?php

namespace Modules\Courriels\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\ResumeAnciens;

/**
 * Le mois déjà présent dans les boîtes au moment où on les relie : tous les
 * messages regroupés dans un seul résumé (choix du propriétaire, qui ne veut pas
 * d'explication mail par mail pour le passé). Ce qui attend encore vient de la base.
 */
class AnciensCourriels
{
    /** Un mois relu, plus le temps de relier toutes les boîtes. */
    private const JOURS = 45;

    private const ESSAIS_PAR_JOUR = 3;

    public function __construct(private Resumeur $resumeur, private Reprise $reprise) {}

    /**
     * Écrit le résumé quand tout est lu, et le refait si une autre boîte est reliée ensuite.
     */
    public function resumer(): ?ResumeAnciens
    {
        if (! $this->estAFaire()) {
            return null;
        }
        $essais = 'courriels.anciens.essais.'.today()->toDateString();
        Cache::add($essais, 0, now()->addDay());
        if (Cache::increment($essais) > self::ESSAIS_PAR_JOUR) {
            return null;
        }

        $courriels = $this->couverts()->latest('recu_le')->get();
        $resume = new ResumeAnciens(['du' => $this->reprise->etat()['depuis'] ?? $courriels->last()->recu_le, 'au' => $courriels->first()->recu_le, 'nombre' => $courriels->count(), 'fait_le' => now()]);
        $ecrit = $this->resumeur->resumerEnsemble($resume->periodeEnClair(), $courriels
            ->filter(fn (Courriel $c): bool => filled($c->resume) && (! in_array($c->categorie?->value, CategorieCourriel::secondaires(), true) || $c->suivi !== SuiviCourriel::Aucun))
            ->map(fn (Courriel $c): array => [
                'date' => (string) $c->recu_le?->translatedFormat('j F'), 'expediteur' => $c->expediteur(), 'sujet' => Str::limit((string) $c->sujet, 120),
                'resume' => (string) $c->resume, 'suivi' => $c->suivi->libelle(),
            ])->values()->all());
        if ($ecrit === null) {
            return null;
        }

        $resume->contenu = ['synthese' => Str::limit($ecrit['synthese'], 5000), 'fait' => array_map(fn (string $l): string => Str::limit(trim($l), 400), array_slice($ecrit['fait'], 0, 15))];
        $resume->save();
        ResumeAnciens::query()->whereKeyNot($resume->id)->delete();

        return $resume;
    }

    /**
     * Ce que ces messages demandent encore, le plus pressé d'abord.
     *
     * @return Builder<Courriel>
     */
    public function enAttente(): Builder
    {
        return Courriel::query()->where('ancien', true)->aTraiter()->parEcheance();
    }

    private function estAFaire(): bool
    {
        if (! $this->resumeur->estDisponible() || ! $this->reprise->etat()['commencee'] || $this->reprise->avanceEncore() || Reprise::aLire()->exists()) {
            return false;
        }

        $dernier = ResumeAnciens::dernier();
        $finie = Reprise::termineeDepuis();

        return ($dernier === null || $finie?->gt($dernier->fait_le) === true) && $this->couverts()->whereNotNull('resume')->exists();
    }

    /**
     * @return Builder<Courriel>
     */
    private function couverts(): Builder
    {
        return Courriel::query()->where('ancien', true)->where('recu_le', '>=', today()->subDays(self::JOURS));
    }
}

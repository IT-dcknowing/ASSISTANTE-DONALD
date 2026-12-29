<?php

namespace Modules\Finances\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Finances\Enums\Nature;
use Modules\Finances\Enums\Sens;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\LigneBudget;
use Modules\Finances\Models\Mouvement;

/**
 * Calculs de trésorerie et d'exécution budgétaire (cahier §10).
 */
class Tresorerie
{
    /**
     * Soldes de chaque compte sur la période, plus les totaux cabinet et perso.
     *
     * @return array{comptes: Collection<int, array{compte: Compte, ouverture: int, encaissements: int, decaissements: int, cloture: int}>, totaux: array<string, array{ouverture: int, encaissements: int, decaissements: int, cloture: int}>}
     */
    public function soldes(Carbon $debut, Carbon $fin): array
    {
        $comptes = Compte::query()->orderBy('perimetre')->orderBy('id')->get()->map(function (Compte $compte) use ($debut, $fin): array {
            $avant = $this->somme($compte->mouvements()->where('date', '<', $debut->toDateString()));
            $periode = $compte->mouvements()->where('valide', true)->whereBetween('date', [$debut->toDateString(), $fin->toDateString()]);

            $encaissements = (int) (clone $periode)->where('sens', Sens::Encaissement)->sum('montant');
            $decaissements = (int) (clone $periode)->where('sens', Sens::Decaissement)->sum('montant');
            $ouverture = $compte->solde_ouverture + $avant;

            return [
                'compte' => $compte,
                'ouverture' => $ouverture,
                'encaissements' => $encaissements,
                'decaissements' => $decaissements,
                'cloture' => $ouverture + $encaissements - $decaissements,
            ];
        });

        $totaux = [];
        foreach (['cabinet', 'perso'] as $perimetre) {
            $lignes = $comptes->filter(fn (array $l) => $l['compte']->perimetre === $perimetre);
            $totaux[$perimetre] = [
                'ouverture' => (int) $lignes->sum('ouverture'),
                'encaissements' => (int) $lignes->sum('encaissements'),
                'decaissements' => (int) $lignes->sum('decaissements'),
                'cloture' => (int) $lignes->sum('cloture'),
            ];
        }

        return ['comptes' => $comptes, 'totaux' => $totaux];
    }

    public function soldeActuel(Compte $compte): int
    {
        return $compte->solde_ouverture + $this->somme($compte->mouvements());
    }

    /**
     * Transfert interne caisse ↔ banque : double mouvement, hors budget.
     *
     * @return array{0: Mouvement, 1: Mouvement}
     */
    public function transfert(Compte $source, Compte $destination, int $montant, Carbon $date, ?string $note = null, bool $valide = true): array
    {
        if ($source->is($destination) || $montant <= 0) {
            throw new InvalidArgumentException('Transfert invalide.');
        }

        $reference = (string) Str::uuid();
        $commun = ['date' => $date->toDateString(), 'montant' => $montant, 'nature' => Nature::FinancementInterne, 'transfert' => $reference, 'note' => $note, 'valide' => $valide];

        return DB::transaction(fn (): array => [
            Mouvement::query()->create($commun + ['compte_id' => $source->id, 'sens' => Sens::Decaissement, 'tiers' => $destination->libelle]),
            Mouvement::query()->create($commun + ['compte_id' => $destination->id, 'sens' => Sens::Encaissement, 'tiers' => $source->libelle]),
        ]);
    }

    /**
     * Cumul des tirages du perso sur le cabinet pour l'année (cahier §10).
     */
    public function tiragesDeLAnnee(?int $annee = null): int
    {
        $annee ??= (int) now()->year;

        return (int) Mouvement::query()
            ->where('type_financement', 'tirage')
            ->where('sens', Sens::Encaissement)
            ->whereYear('date', $annee)
            ->sum('montant');
    }

    /**
     * Prévu / réalisé / écart par poste, avec le feu vert, orange ou rouge.
     *
     * @return Collection<int, array{sens: string, poste: string, prevu: int, realise: int, ecart: int, pourcentage: float, signal: string}>
     */
    public function executionBudget(string $perimetre, int $annee, int $mois): Collection
    {
        $debut = Carbon::create($annee, $mois, 1)->startOfMonth();
        $fin = $debut->copy()->endOfMonth();

        $realises = Mouvement::query()
            ->join('comptes', 'comptes.id', '=', 'mouvements.compte_id')
            ->where('comptes.perimetre', $perimetre)
            ->where('mouvements.nature', Nature::Operation)
            ->where('mouvements.valide', true)
            ->whereBetween('mouvements.date', [$debut->toDateString(), $fin->toDateString()])
            ->groupBy('mouvements.sens', 'mouvements.poste')
            ->selectRaw('mouvements.sens as sens, mouvements.poste as poste, sum(mouvements.montant) as total')
            ->get()
            ->keyBy(fn (Mouvement $l) => $l->sens->value.'|'.$l->poste);

        $prevus = LigneBudget::query()->where(compact('perimetre', 'annee', 'mois'))->get()->keyBy(fn (LigneBudget $l) => $l->sens.'|'.$l->poste);

        return $prevus->keys()->merge($realises->keys())->unique()->sort()->values()->map(function (string $cle) use ($prevus, $realises): array {
            [$sens, $poste] = explode('|', $cle, 2);
            $prevu = (int) ($prevus->get($cle)?->montant_prevu ?? 0);
            $realise = (int) ($realises->get($cle)?->total ?? 0);
            $ecart = $realise - $prevu;
            $pourcentage = $prevu > 0 ? round($ecart / $prevu * 100, 1) : ($realise > 0 ? 100.0 : 0.0);

            return [
                'sens' => $sens,
                'poste' => $poste ?: 'Sans poste',
                'prevu' => $prevu,
                'realise' => $realise,
                'ecart' => $ecart,
                'pourcentage' => $pourcentage,
                'signal' => self::signal($sens, $pourcentage),
            ];
        });
    }

    /**
     * Vert ≤ 5 %, orange 5 à 15 %, rouge > 15 % — seuls les écarts défavorables comptent :
     * encaissement inférieur ou décaissement supérieur au prévu.
     */
    public static function signal(string $sens, float $pourcentage): string
    {
        $defavorable = $sens === Sens::Encaissement->value ? -$pourcentage : $pourcentage;

        return match (true) {
            $defavorable <= 5 => 'vert',
            $defavorable <= 15 => 'orange',
            default => 'rouge',
        };
    }

    /**
     * @param  HasMany<Mouvement, Compte>|Builder<Mouvement>  $requete
     */
    private function somme($requete): int
    {
        return (int) (clone $requete)->where('valide', true)
            ->selectRaw("coalesce(sum(case when sens = 'encaissement' then montant else -montant end), 0) as solde")
            ->value('solde');
    }
}

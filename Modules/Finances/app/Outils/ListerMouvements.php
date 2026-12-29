<?php

namespace Modules\Finances\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\Mouvement;

class ListerMouvements implements OutilDonalde
{
    public function nom(): string
    {
        return 'lister_mouvements';
    }

    public function description(): string
    {
        return 'Liste les mouvements de trésorerie (encaissements, décaissements, transferts) avec leur identifiant : période (par défaut le mois en cours, ou le mois de la date de début), compte, statut, mot du poste ou du tiers. À utiliser avant de modifier, valider ou supprimer un mouvement, et pour « combien ai-je dépensé en… ? ». Un mouvement « à valider » ne compte pas encore dans les soldes.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'du' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'au' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'compte' => ['type' => 'string', 'enum' => array_column(Compte::parDefaut(), 'code')],
                'statut' => ['type' => 'string', 'enum' => ['a_valider', 'valides', 'tous'], 'description' => 'Défaut : tous. « a_valider » ignore la période.'],
                'recherche' => ['type' => 'string', 'description' => 'Mot du poste, du tiers ou de la note'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $statut = $parametres['statut'] ?? 'tous';
        $du = Carbon::parse($parametres['du'] ?? now()->startOfMonth()->toDateString());
        $au = isset($parametres['au']) ? Carbon::parse($parametres['au']) : $du->copy()->endOfMonth();
        $recherche = trim((string) ($parametres['recherche'] ?? ''));

        $requete = Mouvement::query()
            ->when($statut !== 'a_valider', fn ($q) => $q->whereBetween('date', [$du->toDateString(), $au->toDateString()]))
            ->when($statut !== 'tous', fn ($q) => $q->where('valide', $statut === 'valides'))
            ->when($parametres['compte'] ?? null, fn ($q, $code) => $q->whereHas('compte', fn ($c) => $c->where('code', $code)))
            ->when($recherche !== '', fn ($q) => $q->where(fn ($m) => $m->where('poste', 'like', "%{$recherche}%")->orWhere('tiers', 'like', "%{$recherche}%")->orWhere('note', 'like', "%{$recherche}%")));

        $total = (clone $requete)->count();
        // Les transferts passent d'un compte à l'autre : ni recette, ni dépense.
        $sommes = (clone $requete)->whereNull('transfert')->toBase()->selectRaw('sens, sum(montant) as total')->groupBy('sens')->pluck('total', 'sens');
        $mouvements = $requete->with('compte')->latest('date')->latest('id')->limit(60)->get();

        return [
            'ok' => true,
            'resume' => $total === 0 ? 'Aucun mouvement trouvé.' : "{$total} mouvement(s) trouvé(s).",
            'total_encaissements' => (int) ($sommes['encaissement'] ?? 0),
            'total_decaissements' => (int) ($sommes['decaissement'] ?? 0),
            'liste_coupee' => $total > $mouvements->count(),
            'mouvements' => $mouvements->map(fn (Mouvement $m): array => [
                'id' => $m->id,
                'date' => $m->date->toDateString(),
                'compte' => $m->compte->libelle,
                'sens' => $m->sens->value,
                'montant' => $m->montant,
                'poste' => $m->poste,
                'tiers' => $m->tiers,
                'transfert' => $m->transfert !== null,
                'statut' => $m->valide ? 'validé' : 'à valider',
            ])->all(),
        ];
    }
}

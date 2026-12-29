<?php

namespace Modules\Taches\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;

class ListerTaches implements OutilDonalde
{
    public function nom(): string
    {
        return 'lister_taches';
    }

    public function description(): string
    {
        return "Liste les tâches, triées par priorité : ouvertes par défaut, ou terminées sur une période pour recenser ce qui a été fait. Filtre facultatif par pôle et par date limite (jusqu'au jour donné inclus). Utilise-le avant de répondre à « qu'est-ce que j'ai à faire ? » ou avant de mettre à jour une tâche.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
                'jusqua' => ['type' => 'string', 'description' => 'Date ISO (AAAA-MM-JJ). Par défaut : sans limite.'],
                'recherche' => ['type' => 'string', 'description' => 'Mot à chercher dans le titre'],
                'statut' => ['type' => 'string', 'enum' => ['ouvertes', 'terminees', 'toutes'], 'description' => 'Défaut : ouvertes'],
                'terminees_depuis' => ['type' => 'string', 'description' => 'AAAA-MM-JJ, avec statut terminees (défaut : 7 jours)'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $statut = $parametres['statut'] ?? 'ouvertes';
        $depuis = Carbon::parse($parametres['terminees_depuis'] ?? today()->subDays(6)->toDateString())->startOfDay();

        $taches = Tache::query()
            ->when($statut === 'ouvertes', fn ($q) => $q->ouvertes())
            ->when($statut === 'terminees', fn ($q) => $q->where('statut', StatutTache::Faite)->where('terminee_at', '>=', $depuis))
            ->when($parametres['pole'] ?? null, fn ($q, $pole) => $q->where('pole', $pole))
            ->when($parametres['jusqua'] ?? null, fn ($q, $date) => $q->where('echeance_at', '<=', Carbon::parse($date)->endOfDay()))
            ->when($parametres['recherche'] ?? null, fn ($q, $mot) => $q->where('titre', 'like', '%'.$mot.'%'))
            ->parPriorite()
            ->limit(40)
            ->get();

        return [
            'nombre' => $taches->count(),
            'taches' => $taches->map(fn (Tache $t) => [
                'id' => $t->id,
                'titre' => $t->titre,
                'pole' => $t->pole->value,
                'priorite' => $t->priorite->libelle(),
                'statut' => $t->statut->libelle(),
                'echeance' => $t->echeance_at?->toIso8601String(),
                'terminee_le' => $t->terminee_at?->toIso8601String(),
                'en_retard' => $t->estEnRetard(),
            ])->all(),
        ];
    }
}

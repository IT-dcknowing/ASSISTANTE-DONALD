<?php

namespace Modules\Rituels\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Rituels\Models\Rapport;

/**
 * Relit les briefings et rapports passés. Les rubriques tirées de messages de
 * tiers ne sont pas transmises : ici, Donalde dispose d'outils.
 */
class LireRapports implements OutilDonalde
{
    public function nom(): string
    {
        return 'lire_rapports';
    }

    public function description(): string
    {
        return 'Relit les briefings du matin, relances, rapports du soir et préparations déjà produits (« qu’est-ce que tu m’as dit mardi matin ? »). Le contenu des courriels et messages n’y figure pas : ouvre le lien ou lis-les avec leurs propres outils.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'enum' => array_keys(Rapport::TYPES)],
                'jour' => ['type' => 'string', 'description' => 'AAAA-MM-JJ ; sans jour, les plus récents'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $jour = isset($parametres['jour']) ? Carbon::parse($parametres['jour'])->toDateString() : null;
        $rapports = Rapport::query()
            ->when($parametres['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($jour, fn ($q) => $q->where('jour', $jour))
            ->latest('id')
            ->limit($jour ? 10 : 5)
            ->get();

        return [
            'ok' => true,
            'resume' => $rapports->isEmpty() ? 'Aucun rapport trouvé.' : $rapports->count().' rapport(s).',
            'rapports' => $rapports->map(fn (Rapport $r): array => [
                'id' => $r->id,
                'type' => Rapport::TYPES[$r->type] ?? $r->type,
                'jour' => $r->jour->toDateString(),
                'texte' => $r->enTexte(sansExterne: true),
                'lien' => route('rituels.show', $r),
            ])->all(),
        ];
    }
}

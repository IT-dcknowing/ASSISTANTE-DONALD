<?php

namespace Modules\Agenda\Outils;

use Illuminate\Support\Carbon;
use Modules\Agenda\Services\CreneauxLibres;
use Modules\Core\Contracts\OutilDonalde;

class ChercherCreneaux implements OutilDonalde
{
    public function __construct(private CreneauxLibres $creneaux) {}

    public function nom(): string
    {
        return 'chercher_creneaux';
    }

    public function description(): string
    {
        return 'Donne les plages libres de l’agenda (« quand puis-je recevoir Koné cette semaine ? »). Par défaut : les 7 prochains jours, de 8 h à 18 h, sans le dimanche, 60 minutes au moins. Pour placer des tâches, planifier_taches cherche lui-même la place.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'du' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'au' => ['type' => 'string', 'description' => 'AAAA-MM-JJ'],
                'duree_minutes' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 600],
                'de' => ['type' => 'string', 'description' => 'Heure la plus tôt, HH:MM'],
                'a' => ['type' => 'string', 'description' => 'Heure la plus tard, HH:MM'],
                'dimanche' => ['type' => 'boolean', 'description' => 'Vrai pour compter aussi le dimanche'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $du = Carbon::parse($parametres['du'] ?? now()->toDateString());
        $au = Carbon::parse($parametres['au'] ?? $du->copy()->addDays(isset($parametres['du']) ? 0 : 6)->toDateString());
        $duree = max(10, min(600, (int) ($parametres['duree_minutes'] ?? 60)));

        $plages = $this->creneaux->plages($du, $au, $duree, $parametres['de'] ?? CreneauxLibres::DEBUT, $parametres['a'] ?? CreneauxLibres::FIN, (bool) ($parametres['dimanche'] ?? false));

        return [
            'ok' => true,
            'resume' => $plages->isEmpty() ? "Aucune plage libre de {$duree} minutes sur cette période." : $plages->count().' plage(s) libre(s).',
            'plages' => $plages->take(40)->map(fn (array $p): array => [
                'jour' => $p['debut']->translatedFormat('l j F'),
                'debut' => $p['debut']->toIso8601String(),
                'fin' => $p['fin']->toIso8601String(),
            ])->all(),
        ];
    }
}
